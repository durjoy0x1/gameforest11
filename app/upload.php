<?php
// Secure image-only uploads (JPEG / PNG / WEBP)

function allowed_image_types(): array
{
    return [
        'jpg' => ['mime' => 'image/jpeg', 'type' => IMAGETYPE_JPEG],
        'jpeg' => ['mime' => 'image/jpeg', 'type' => IMAGETYPE_JPEG],
        'png' => ['mime' => 'image/png', 'type' => IMAGETYPE_PNG],
        'webp' => ['mime' => 'image/webp', 'type' => IMAGETYPE_WEBP],
    ];
}
function max_upload_bytes(): int
{
    $mb = (float)setting('max_upload_mb', 5);
    $mb = max(0.5, min(15, $mb));
    return (int)($mb * 1024 * 1024);
}
function upload_error_text(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return 'The file is too large.';
        case UPLOAD_ERR_PARTIAL: return 'The upload was interrupted. Please try again.';
        case UPLOAD_ERR_NO_FILE: return 'Please choose an image file.';
        default: return 'The upload failed. Please try again.';
    }
}
/** Check magic bytes against the claimed raster type. */
function image_magic_ok(string $file, int $type): bool
{
    $h = @file_get_contents($file, false, null, 0, 16);
    if ($h === false || strlen($h) < 12) { return false; }
    if ($type === IMAGETYPE_JPEG) { return substr($h, 0, 3) === "\xFF\xD8\xFF"; }
    if ($type === IMAGETYPE_PNG) { return substr($h, 0, 8) === "\x89PNG\r\n\x1a\n"; }
    if ($type === IMAGETYPE_WEBP) { return substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP'; }
    return false;
}
/**
 * Validates an uploaded image. Returns ['ok'=>true,'tmp'=>..,'ext'=>..,'mime'=>..,'w'=>..,'h'=>..,'size'=>..] or ['ok'=>false,'error'=>..]
 * Does not move the file.
 */
function validate_image_upload(?array $f, ?int $maxBytes = null): array
{
    $maxBytes = $maxBytes ?? max_upload_bytes();
    if (!$f || !isset($f['error']) || is_array($f['error'])) { return ['ok' => false, 'error' => 'Please choose an image file.']; }
    if ($f['error'] !== UPLOAD_ERR_OK) { return ['ok' => false, 'error' => upload_error_text((int)$f['error'])]; }
    if (!is_uploaded_file($f['tmp_name'])) { return ['ok' => false, 'error' => 'Invalid upload.']; }
    if ($f['size'] > $maxBytes || $f['size'] <= 0) {
        return ['ok' => false, 'error' => 'The image is too large (max ' . round($maxBytes / 1048576, 1) . ' MB).'];
    }
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    $types = allowed_image_types();
    $bad = ['ok' => false, 'error' => 'Only image files are accepted (JPG, PNG or WEBP). Videos, PDFs and other files are not allowed.'];
    if (!isset($types[$ext])) { return $bad; }
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string)finfo_file($fi, $f['tmp_name']);
        finfo_close($fi);
    }
    if ($mime === '' || $mime !== $types[$ext]['mime']) { return $bad; }
    $info = @getimagesize($f['tmp_name']);
    if (!$info || $info[2] !== $types[$ext]['type'] || $info[0] < 1 || $info[1] < 1) { return $bad; }
    if ($info[0] * $info[1] > 40000000) { return ['ok' => false, 'error' => 'The image dimensions are too large.']; }
    if (!image_magic_ok($f['tmp_name'], $info[2])) { return $bad; }
    $norm = $ext === 'jpeg' ? 'jpg' : $ext;
    return ['ok' => true, 'tmp' => $f['tmp_name'], 'ext' => $norm, 'mime' => $mime, 'w' => (int)$info[0], 'h' => (int)$info[1], 'size' => (int)$f['size'], 'type' => $info[2]];
}
/** Re-encode through GD (strips hidden payloads/metadata) when available; otherwise plain move. */
function store_validated_image(array $v, string $destAbs): bool
{
    $dir = dirname($destAbs);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) { return false; }
    if (function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng')) {
        $img = null;
        if ($v['type'] === IMAGETYPE_JPEG) { $img = @imagecreatefromjpeg($v['tmp']); }
        elseif ($v['type'] === IMAGETYPE_PNG) { $img = @imagecreatefrompng($v['tmp']); }
        elseif ($v['type'] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) { $img = @imagecreatefromwebp($v['tmp']); }
        if ($img) {
            $ok = false;
            if ($v['type'] === IMAGETYPE_JPEG) { $ok = @imagejpeg($img, $destAbs, 90); }
            elseif ($v['type'] === IMAGETYPE_PNG) { imagesavealpha($img, true); $ok = @imagepng($img, $destAbs, 6); }
            elseif (function_exists('imagewebp')) { imagesavealpha($img, true); $ok = @imagewebp($img, $destAbs, 88); }
            imagedestroy($img);
            if ($ok && is_file($destAbs)) { @chmod($destAbs, 0640); return true; }
        }
    }
    if (@move_uploaded_file($v['tmp'], $destAbs)) { @chmod($destAbs, 0640); return true; }
    return false;
}
/** Store a private order image (payment proof or form upload). Returns file row id. */
function save_private_image(array $v, int $orderId, string $kind, string $fieldKey = ''): ?int
{
    $sub = ($kind === 'proof' ? 'proofs' : 'order_files') . '/' . gmdate('Y/m');
    $name = rand_hex(16) . '.' . $v['ext'];
    $rel = $sub . '/' . $name;
    if (!store_validated_image($v, GF_STORAGE . '/' . $rel)) { return null; }
    $size = (int)@filesize(GF_STORAGE . '/' . $rel);
    q('INSERT INTO files (order_id,kind,field_key,path,mime,size,uploaded_at) VALUES (?,?,?,?,?,?,?)',
        [$orderId, $kind, $fieldKey, $rel, $v['mime'], $size, now()]);
    return insert_id();
}
/** Store a public asset (logo, banner, game image). Returns relative path "uploads/..." or null. */
function save_public_image(array $v): ?string
{
    $pub = defined('GF_PUBLIC') ? GF_PUBLIC : GF_ROOT . '/public';
    $rel = 'uploads/' . gmdate('Y') . '/' . rand_hex(10) . '.' . $v['ext'];
    if (!store_validated_image($v, $pub . '/' . $rel)) { return null; }
    @chmod($pub . '/' . $rel, 0644);
    return $rel;
}
/** Stream a stored private file to the browser. */
function stream_private_file(array $file): void
{
    $abs = realpath(GF_STORAGE . '/' . $file['path']);
    $root = realpath(GF_STORAGE);
    if (!$abs || !$root || strpos($abs, $root) !== 0 || !is_file($abs)) { abort(404); }
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: ' . $file['mime']);
    header('Content-Length: ' . filesize($abs));
    header('Content-Disposition: inline; filename="proof.' . pathinfo($abs, PATHINFO_EXTENSION) . '"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    readfile($abs);
    exit;
}
