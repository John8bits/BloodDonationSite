<?php
function blife_validate_post_location(string $province, string $city, string $barangay, string $latitude, string $longitude, array $provinces): array|false
{
    $province = trim($province);
    $city = trim($city);
    $barangay = trim($barangay);
    if (!in_array($province, $provinces, true) || $city === '' || strlen($city) > 120 || strlen($barangay) > 120 || strlen($city . ', ' . $province) > 120) {
        return false;
    }
    $area = function_exists('blife_psgc_area') ? blife_psgc_area($province) : null;
    $cityRecord = $area !== null && function_exists('blife_psgc_city') ? blife_psgc_city($area['name'], $city) : null;
    if ($cityRecord === null) return false;
    if ($barangay !== '') {
        $validBarangay = false;
        foreach ($cityRecord['barangays'] ?? [] as $record) {
            if (blife_psgc_key((string) ($record[1] ?? '')) === blife_psgc_key($barangay)) {
                $validBarangay = true;
                break;
            }
        }
        if (!$validBarangay) return false;
    }
    $latitudeValue = null;
    $longitudeValue = null;
    if ($latitude !== '' || $longitude !== '') {
        if (!is_numeric($latitude) || !is_numeric($longitude)) return false;
        $latitudeValue = (float) $latitude;
        $longitudeValue = (float) $longitude;
        // Broad Philippines bounds; map selection is also constrained to this area.
        if (!is_finite($latitudeValue) || !is_finite($longitudeValue) || $latitudeValue < 4.0 || $latitudeValue > 21.7 || $longitudeValue < 114.0 || $longitudeValue > 127.5) {
            return false;
        }
    }
    return [
        'province' => $province,
        'city' => $city,
        'barangay' => $barangay !== '' ? $barangay : null,
        'latitude' => $latitudeValue === null ? null : number_format($latitudeValue, 7, '.', ''),
        'longitude' => $longitudeValue === null ? null : number_format($longitudeValue, 7, '.', ''),
    ];
}
