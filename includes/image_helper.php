<?php
/**
 * SwiftDrive Rentals - Shared Media & Fleet Image Helper
 * Combines inspection photo upload and canonical fleet image resolution.
 */

if (!function_exists('swiftdrive_fleet_image_map')) {
    function swiftdrive_fleet_image_map(): array {
        return [
            'suzuki-wagonr' => 'assets/images/fleet/suzuki-wagonr.jpeg',
            'toyota-corolla-axio' => 'assets/images/fleet/toyota-corolla-axio.jpeg',
            'toyota-prius-alpha' => 'assets/images/fleet/toyota-prius-alpha.jpeg',
            'honda-cr-v' => 'assets/images/fleet/honda-crv.jpeg',
            'honda-crv' => 'assets/images/fleet/honda-crv.jpeg',
            'toyota-rush' => 'assets/images/fleet/toyota-rush.jpeg',
            'toyota-land-cruiser-prado' => 'assets/images/fleet/toyota-land-cruiser-prado.jpeg',
            'toyota-kdh-super-gl-van' => 'assets/images/fleet/toyota-kdh-van.jpeg',
            'toyota-kdh-van' => 'assets/images/fleet/toyota-kdh-van.jpeg',
            'nissan-caravan-nv350-high-roof' => 'assets/images/fleet/nissan-caravan-nv350.jpeg',
            'nissan-caravan-nv350' => 'assets/images/fleet/nissan-caravan-nv350.jpeg',
            'mercedes-benz-c-200-amg-line' => 'assets/images/fleet/mercedes-benz-c200.jpeg',
            'mercedes-benz-c200' => 'assets/images/fleet/mercedes-benz-c200.jpeg',
            'bmw-520d-m-sport' => 'assets/images/fleet/bmw-520d.jpeg',
            'bmw-520d' => 'assets/images/fleet/bmw-520d.jpeg',
            'hyundai-ioniq-5-long-range-ev' => 'assets/images/fleet/hyundai-ioniq-5.jpeg',
            'hyundai-ioniq-5' => 'assets/images/fleet/hyundai-ioniq-5.jpeg',
            'mg-zs-ev-trophy' => 'assets/images/fleet/mg-zs-ev.jpeg',
            'mg-zs-ev' => 'assets/images/fleet/mg-zs-ev.jpeg',
            'nissan-leaf-e-62kwh' => 'assets/images/fleet/nissan-leaf.jpeg',
            'nissan-leaf' => 'assets/images/fleet/nissan-leaf.jpeg',
            'suzuki-alto-800-lxi' => 'assets/images/fleet/suzuki-alto.jpeg',
            'suzuki-alto' => 'assets/images/fleet/suzuki-alto.jpeg',
            'suzuki-jimny-allgrip-4x4' => 'assets/images/fleet/suzuki-jimny.jpeg',
            'suzuki-jimny' => 'assets/images/fleet/suzuki-jimny.jpeg',
            'toyota-hiace-commuter-gl' => 'assets/images/fleet/toyota-hiace-commuter.jpeg',
            'toyota-hiace-commuter' => 'assets/images/fleet/toyota-hiace-commuter.jpeg',
            'land-rover-discovery' => 'assets/images/fleet/land-rover-discovery.jpeg',
            'tesla-model-y' => 'assets/images/fleet/tesla-model-y.jpeg',
        ];
    }
}

if (!function_exists('swiftdrive_upload_condition_photo')) {
    function swiftdrive_upload_condition_photo(array $file, int $booking_id, string $stage): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Photo upload failed.'];
        }
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return ['ok' => false, 'error' => 'Only JPG, PNG, and WEBP images are allowed.'];
        }
        $dir = __DIR__ . '/../assets/uploads/inspections';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $filename = 'insp_' . $booking_id . '_' . $stage . '_' . time() . '.' . $ext;
        $dest = $dir . '/' . $filename;
        if (!move_uploaded_file((string)$file['tmp_name'], $dest)) {
            return ['ok' => false, 'error' => 'Could not save uploaded inspection photo.'];
        }
        return ['ok' => true, 'path' => 'assets/uploads/inspections/' . $filename];
    }
}

if (!function_exists('swiftdrive_resolve_image_src')) {
    function swiftdrive_resolve_image_src(string $image_url, array $meta = [], string $prefix = ''): string {
        $base_dir = dirname(__DIR__);
        $fallback = $prefix . 'assets/images/fleet/suzuki-alto.jpeg';

        $clean = str_replace('\\', '/', trim($image_url));
        $clean = preg_replace('#^[A-Za-z]:/xampp/htdocs/[^/]+/#i', '', $clean);
        $clean = ltrim($clean, '/');

        if (preg_match('#^https?://#i', $image_url)) {
            return trim($image_url);
        }

        $make = strtolower(trim((string)($meta['make'] ?? '')));
        $model = strtolower(trim((string)($meta['model'] ?? '')));
        $slug_full = trim((string)preg_replace('/[^a-z0-9]+/', '-', "$make-$model"), '-');
        $map = swiftdrive_fleet_image_map();

        if ($slug_full !== '' && isset($map[$slug_full]) && file_exists($base_dir . '/' . $map[$slug_full])) {
            return $prefix . $map[$slug_full];
        }

        $candidates = [];
        if ($clean !== '') {
            $candidates[] = str_starts_with($clean, 'assets/') ? $clean : ('assets/images/fleet/' . basename($clean));
            $base_name = pathinfo(basename($clean), PATHINFO_FILENAME);
            foreach (['jpeg', 'jpg', 'png', 'webp'] as $ext) {
                $candidates[] = "assets/images/fleet/{$base_name}.{$ext}";
            }
        }
        if ($slug_full !== '') {
            foreach (['jpeg', 'jpg', 'png', 'webp'] as $ext) {
                $candidates[] = "assets/images/fleet/{$slug_full}.{$ext}";
            }
        }

        foreach (array_values(array_unique($candidates)) as $path) {
            if (file_exists($base_dir . '/' . $path)) {
                return $prefix . $path;
            }
        }

        return $slug_full !== '' && isset($map[$slug_full]) ? ($prefix . $map[$slug_full]) : $fallback;
    }
}
