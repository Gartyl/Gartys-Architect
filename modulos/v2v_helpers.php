<?php
// ==============================================================================
// --- V2V_HELPERS.PHP: RECORTE Y REINSERCIÓN DE TRAMOS V2V CON FFMPEG ---
// ==============================================================================

if (!function_exists('obtenerMetadataCompletaVideo')) {
    function obtenerMetadataCompletaVideo(string $rutaVideo): array {
        $info = [
            'width'     => 0,
            'height'    => 0,
            'fps'       => 24.0,
            'frames'    => 0,
            'has_audio' => false
        ];
        if (!is_file($rutaVideo)) return $info;

        $cmd = 'ffprobe -v error -count_frames -show_entries stream=codec_type,width,height,r_frame_rate,nb_read_frames,nb_frames,duration -of json '
             . escapeshellarg($rutaVideo);
        $raw = shell_exec($cmd);
        if (!$raw) return $info;

        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['streams'])) return $info;

        foreach ($json['streams'] as $st) {
            $type = $st['codec_type'] ?? '';
            if ($type === 'audio') {
                $info['has_audio'] = true;
            } elseif ($type === 'video' && $info['width'] === 0) {
                $info['width']  = intval($st['width'] ?? 0);
                $info['height'] = intval($st['height'] ?? 0);

                $rate = (string)($st['r_frame_rate'] ?? '');
                if (strpos($rate, '/') !== false) {
                    [$n, $d] = explode('/', $rate, 2);
                    if (floatval($d) > 0) $info['fps'] = floatval($n) / floatval($d);
                } elseif (is_numeric($rate) && floatval($rate) > 0) {
                    $info['fps'] = floatval($rate);
                }
                if ($info['fps'] <= 0.0 || $info['fps'] > 120.0) $info['fps'] = 24.0;

                if (!empty($st['nb_read_frames']) && is_numeric($st['nb_read_frames'])) {
                    $info['frames'] = intval($st['nb_read_frames']);
                } elseif (!empty($st['nb_frames']) && is_numeric($st['nb_frames'])) {
                    $info['frames'] = intval($st['nb_frames']);
                } elseif (!empty($st['duration']) && is_numeric($st['duration'])) {
                    $info['frames'] = max(1, intval(round(floatval($st['duration']) * $info['fps'])));
                }
            }
        }
        return $info;
    }
}

if (!function_exists('registrarTrabajoReinsercionV2V')) {
    function registrarTrabajoReinsercionV2V(
        int $historialId,
        string $origTempPath,
        int $startFrame,
        int $capFrames,
        float $fps,
        int $origFrames
    ): void {
        if ($historialId <= 0 || !is_file($origTempPath)) return;
        $tmpDir = sys_get_temp_dir();

        // Limpieza de temporales antiguos (más de 20 minutos)
        foreach (glob($tmpDir . '/garty_v2v_*') ?: [] as $old) {
            if (is_file($old) && (time() - @filemtime($old)) > 1200) {
                @unlink($old);
            }
        }

        $jobFile = $tmpDir . '/garty_v2v_job_' . $historialId . '.json';
        @file_put_contents($jobFile, json_encode([
            'orig_path'   => $origTempPath,
            'start_frame' => max(0, $startFrame),
            'cap_frames'  => max(0, $capFrames),
            'fps'         => $fps > 0 ? $fps : 24.0,
            'orig_frames' => max(0, $origFrames),
            'created_at'  => time()
        ]));
    }
}

if (!function_exists('reinsertarTramoV2VEnOriginal')) {
    function reinsertarTramoV2VEnOriginal(string $mp4Binary, int $historialId): string {
        if ($historialId <= 0 || strlen($mp4Binary) < 1000) {
            return $mp4Binary;
        }

        $tmpDir   = sys_get_temp_dir();
        $jobFile  = $tmpDir . '/garty_v2v_job_' . $historialId . '.json';
        $doneFile = $tmpDir . '/garty_v2v_done_' . $historialId . '.mp4';
        $lockFile = $tmpDir . '/garty_v2v_lock_' . $historialId . '.lock';

        // Salida rápida si no hay trabajo pendiente ni resultado cacheado para este historial
        if (!is_file($jobFile) && !is_file($doneFile)) {
            return $mp4Binary;
        }

        $lockFp = @fopen($lockFile, 'c+');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            // Si el otro worker (Angel o check_ticket) ya terminó FFmpeg, devolvemos el mismo MP4 ensamblado
            if (is_file($doneFile) && filesize($doneFile) > 1000) {
                $cached = @file_get_contents($doneFile);
                if ($cached !== false && strlen($cached) > 1000) {
                    return $cached;
                }
            }

            if (!is_file($jobFile)) {
                return $mp4Binary;
            }

            $job = json_decode((string)@file_get_contents($jobFile), true);
            $origPath = is_array($job) ? (string)($job['orig_path'] ?? '') : '';
            if (!is_array($job) || $origPath === '' || !is_file($origPath)) {
                @unlink($jobFile);
                return $mp4Binary;
            }

            $tmpEdited = $tmpDir . '/garty_v2v_ed_' . uniqid() . '.mp4';
            $tmpOut    = $tmpDir . '/garty_v2v_out_' . uniqid() . '.mp4';
            file_put_contents($tmpEdited, $mp4Binary);

            $origInfo = obtenerMetadataCompletaVideo($origPath);
            $edInfo   = obtenerMetadataCompletaVideo($tmpEdited);

            $start        = max(0, intval($job['start_frame'] ?? 0));
            $origFrames   = $origInfo['frames'] > 0 ? $origInfo['frames'] : intval($job['orig_frames'] ?? 0);
            $editedFrames = $edInfo['frames'] > 0 ? $edInfo['frames'] : max(1, intval($job['cap_frames'] ?? 1));
            $end          = $start + $editedFrames;

            if ($start === 0 && $origFrames > 0 && $end >= $origFrames) {
                @unlink($jobFile);
                @unlink($origPath);
                @unlink($tmpEdited);
                return $mp4Binary;
            }

            $w = $origInfo['width'] > 0 ? $origInfo['width'] : max(2, $edInfo['width']);
            $h = $origInfo['height'] > 0 ? $origInfo['height'] : max(2, $edInfo['height']);
            if ($w % 2 !== 0) $w++;
            if ($h % 2 !== 0) $h++;

            $fps    = $origInfo['fps'] > 0 ? $origInfo['fps'] : floatval($job['fps'] ?? 24.0);
            $fpsStr = rtrim(rtrim(number_format($fps, 3, '.', ''), '0'), '.');

            $hasPre  = ($start > 0);
            $hasPost = ($origFrames === 0 || $end < $origFrames);

            $parts = [];
            $concatInputs = '';
            $segCount = 0;

            if ($hasPre && $hasPost) {
                $parts[] = '[0:v]split=2[orig0][orig1]';
                $preIn  = '[orig0]';
                $postIn = '[orig1]';
            } else {
                $preIn  = '[0:v]';
                $postIn = '[0:v]';
            }

            if ($hasPre) {
                $parts[] = "{$preIn}trim=start_frame=0:end_frame={$start},settb=1/60000,setpts=N/({$fpsStr}*TB),setsar=1,format=yuv420p[v0]";
                $concatInputs .= '[v0]';
                $segCount++;
            }

            $parts[] = "[1:v]scale={$w}:{$h}:flags=lanczos,setsar=1,settb=1/60000,setpts=N/({$fpsStr}*TB),format=yuv420p[v1]";
            $concatInputs .= '[v1]';
            $segCount++;

            if ($hasPost) {
                $parts[] = "{$postIn}trim=start_frame={$end},settb=1/60000,setpts=N/({$fpsStr}*TB),setsar=1,format=yuv420p[v2]";
                $concatInputs .= '[v2]';
                $segCount++;
            }

            $parts[] = "{$concatInputs}concat=n={$segCount}:v=1:a=0[vout]";
            $filterComplex = implode(';', $parts);

            $code  = 1;
            $ffLog = [];
            if ($origInfo['has_audio']) {
                $cmd = sprintf(
                    'ffmpeg -y -i %s -i %s -filter_complex %s -map "[vout]" -map 0:a:0 -c:v libx264 -pix_fmt yuv420p -r %s -crf 18 -preset fast -c:a aac -b:a 192k -movflags +faststart %s 2>&1',
                    escapeshellarg($origPath),
                    escapeshellarg($tmpEdited),
                    escapeshellarg($filterComplex),
                    $fpsStr,
                    escapeshellarg($tmpOut)
                );
                exec($cmd, $ffLog, $code);
            }

            if ($code !== 0 || !is_file($tmpOut) || filesize($tmpOut) < 1000) {
                @unlink($tmpOut);
                $ffLog2 = [];
                $cmdNoAud = sprintf(
                    'ffmpeg -y -i %s -i %s -filter_complex %s -map "[vout]" -an -c:v libx264 -pix_fmt yuv420p -r %s -crf 18 -preset fast -movflags +faststart %s 2>&1',
                    escapeshellarg($origPath),
                    escapeshellarg($tmpEdited),
                    escapeshellarg($filterComplex),
                    $fpsStr,
                    escapeshellarg($tmpOut)
                );
                exec($cmdNoAud, $ffLog2, $code);
                if ($code !== 0) $ffLog = array_merge($ffLog, ['--- NO AUDIO FALLBACK ---'], $ffLog2);
            }

            if ($code !== 0 || !is_file($tmpOut) || filesize($tmpOut) < 1000) {
                @file_put_contents(
                    $tmpDir . '/garty_v2v_last_error.log',
                    date('c') . " [hist={$historialId}] code={$code}\nCMD_FILTER: {$filterComplex}\n" . implode("\n", $ffLog) . "\n"
                );
                $resultado = $mp4Binary;
            } else {
                $resultado = file_get_contents($tmpOut) ?: $mp4Binary;
                @copy($tmpOut, $doneFile);
            }

            @unlink($jobFile);
            @unlink($origPath);
            @unlink($tmpEdited);
            @unlink($tmpOut);
            return $resultado;
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }
}