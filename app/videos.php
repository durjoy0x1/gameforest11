<?php
// Game-specific video tutorials (YouTube embeds or uploaded MP4/WebM files).
// Each video belongs to exactly one game and is shown only on that game's page,
// below the packs & prices. Disabled videos are never shown publicly.

/** Extract the 11-character YouTube video ID from any common YouTube URL form. */
function youtube_id(string $url): ?string
{
    $url = trim($url);
    if ($url === '') { return null; }
    if (preg_match('~^[A-Za-z0-9_-]{11}$~', $url)) { return $url; }
    $p = parse_url($url);
    if (!$p || empty($p['host'])) { return null; }
    $host = strtolower(preg_replace('~^(www\.|m\.|music\.)~', '', $p['host']));
    $path = $p['path'] ?? '';
    $id = null;
    if ($host === 'youtu.be') {
        $id = explode('/', trim($path, '/'))[0] ?? null;
    } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
        if (preg_match('~^/(?:embed|shorts|live|v)/([^/?#]+)~', $path, $m)) {
            $id = $m[1];
        } elseif ($path === '/watch' || $path === '/watch/') {
            parse_str($p['query'] ?? '', $qs);
            $id = is_string($qs['v'] ?? null) ? $qs['v'] : null;
        }
    }
    return ($id !== null && preg_match('~^[A-Za-z0-9_-]{11}$~', $id)) ? $id : null;
}
function youtube_embed_url(string $id): string
{
    return 'https://www.youtube-nocookie.com/embed/' . rawurlencode($id) . '?rel=0&modestbranding=1';
}

function game_videos_public(int $gameId): array
{
    return fetch_all('SELECT * FROM game_videos WHERE game_id=? AND is_enabled=1 ORDER BY sort_order, id', [$gameId]);
}

/** HTML for one responsive player. Used on the public page and for the admin preview. */
function video_player_html(array $v): string
{
    if ($v['source'] === 'file' && $v['file_path'] !== '') {
        $src = media_url($v['file_path']);
        if ($src === '') { return ''; }
        return '<div class="video-frame"><video controls preload="metadata" playsinline src="' . e($src) . '"></video></div>';
    }
    if ($v['youtube_id'] === '') { return ''; }
    return '<div class="video-frame"><iframe src="' . e(youtube_embed_url($v['youtube_id'])) . '" title="' . e($v['title']) . '" loading="lazy"'
        . ' allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
}

function video_max_bytes(): int
{
    $mb = max(1, min(500, (int)setting('video_max_mb', 50)));
    return $mb * 1048576;
}
/** Validate an uploaded MP4/WebM by extension, MIME and magic bytes. */
function validate_video_upload(?array $f): array
{
    if (!$f || !isset($f['error']) || is_array($f['error'])) { return ['ok' => false, 'error' => 'Please choose a video file.']; }
    if ($f['error'] !== UPLOAD_ERR_OK) { return ['ok' => false, 'error' => upload_error_text((int)$f['error']) . ' (Server limit: ' . ini_get('upload_max_filesize') . '.)']; }
    if (!is_uploaded_file($f['tmp_name'])) { return ['ok' => false, 'error' => 'Invalid upload.']; }
    $max = video_max_bytes();
    if ($f['size'] <= 0 || $f['size'] > $max) { return ['ok' => false, 'error' => 'The video is too large (max ' . round($max / 1048576) . ' MB).']; }
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    $bad = ['ok' => false, 'error' => 'Only MP4 or WebM video files are accepted.'];
    if (!in_array($ext, ['mp4', 'webm'], true)) { return $bad; }
    $h = (string)@file_get_contents($f['tmp_name'], false, null, 0, 16);
    $magicOk = $ext === 'mp4' ? substr($h, 4, 4) === 'ftyp' : substr($h, 0, 4) === "\x1A\x45\xDF\xA3";
    if (!$magicOk) { return $bad; }
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string)finfo_file($fi, $f['tmp_name']);
        finfo_close($fi);
        if (!in_array($mime, ['video/mp4', 'video/webm', 'application/octet-stream', 'video/x-matroska'], true)) { return $bad; }
    }
    return ['ok' => true, 'tmp' => $f['tmp_name'], 'ext' => $ext];
}
function save_public_video(array $v): ?string
{
    $pub = defined('GF_PUBLIC') ? GF_PUBLIC : GF_ROOT . '/public';
    $rel = 'uploads/videos/' . gmdate('Y') . '/' . rand_hex(12) . '.' . $v['ext'];
    $dir = dirname($pub . '/' . $rel);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { return null; }
    if (!@move_uploaded_file($v['tmp'], $pub . '/' . $rel)) { return null; }
    @chmod($pub . '/' . $rel, 0644);
    return $rel;
}
function delete_public_video(string $rel): void
{
    if (strpos($rel, 'uploads/videos/') !== 0 || strpos($rel, '..') !== false) { return; }
    $pub = defined('GF_PUBLIC') ? GF_PUBLIC : GF_ROOT . '/public';
    $abs = realpath($pub . '/' . $rel);
    $root = realpath($pub . '/uploads/videos');
    if ($abs && $root && strpos($abs, $root) === 0 && is_file($abs)) { @unlink($abs); }
}
