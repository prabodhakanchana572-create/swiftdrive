<?php
/**
 * SwiftDrive Rentals - Condition Photo Upload Helper (Hardened)
 * Validates upload errors, file size (max 5MB), file extension, real MIME type (finfo),
 * and generates unpredictable filenames to prevent overwrites or script execution.
 */

require_once __DIR__ . '/image_helper.php';

if (!function_exists('swiftdrive_upload_condition_photo')) {
    function swiftdrive_upload_condition_photo(array $file, int $booking_id, string $stage): array {
        $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Photo upload failed (error code ' . $errorCode . ').'];
        }

        // 1. File size limit: 5 MB
        $maxBytes = 5 * 1024 * 1024;
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'error' => 'Image size must be between 1 byte and 5 MB.'];
        }

        // 2. Allow-listed extension
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'error' => 'Only JPG, PNG, and WEBP images are allowed.'];
        }

        // 3. Verify real MIME type using Fileinfo
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['ok' => false, 'error' => 'Invalid uploaded file source.'];
        }
        $allowedMime = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)finfo_file($finfo, $tmpName);
                finfo_close($finfo);
            }
        }
        if ($mime !== '' && !isset($allowedMime[$mime])) {
            return ['ok' => false, 'error' => 'Uploaded file content is not a valid JPG, PNG, or WEBP image.'];
        }

        // 4. Safe destination path & unpredictable filename
        $safeStage = preg_replace('/[^a-z0-9_-]/i', '', $stage) ?: 'inspection';
        $dir = __DIR__ . '/../assets/uploads/inspections';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $rand = bin2hex(random_bytes(8));
        $filename = 'insp_' . max(0, $booking_id) . '_' . strtolower($safeStage) . '_' . $rand . '.' . ($allowedMime[$mime] ?? $ext);
        $dest = $dir . '/' . $filename;

        if (!move_uploaded_file($tmpName, $dest)) {
            return ['ok' => false, 'error' => 'Could not save uploaded inspection photo.'];
        }

        return ['ok' => true, 'path' => 'assets/uploads/inspections/' . $filename];
    }
}
