<?php
function blife_location_picker(array $provinces, string $prefix, string $id, array $value = [], ?string $provinceFieldName = null, bool $showMap = true): void
{
    $provinceFieldName = $provinceFieldName ?: $prefix . '_province';
    $escape = static fn($item): string => htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8');
    $province = $value['province'] ?? '';
    $latitude = $value['latitude'] ?? '';
    $longitude = $value['longitude'] ?? '';
    ?>
    <section class="location-picker" data-location-picker data-prefix="<?= $escape($prefix) ?>" data-location-api="../api/philippine_locations.php" data-current-province="<?= $escape($province) ?>" data-current-city="<?= $escape($value['city'] ?? '') ?>" data-current-barangay="<?= $escape($value['barangay'] ?? '') ?>">
        <div class="form-row location-fields">
            <label>Province
                <select name="<?= $escape($provinceFieldName) ?>" required data-location-province><option value="">Loading provinces...</option></select>
            </label>
            <label>City / Municipality
                <select name="<?= $escape($prefix) ?>_city" required disabled data-location-city><option value="">Select province first</option></select>
            </label>
            <label>Barangay <span class="optional"></span>
                <select name="<?= $escape($prefix) ?>_barangay" disabled data-location-barangay><option value="">Select city / municipality first</option></select>
            </label>
        </div>
        <?php if ($showMap): ?>
            <p class="form-help location-privacy-note">Choose a public donation site or general area. Please do not pin a home address.</p>
            <div class="location-map" id="<?= $escape($id) ?>" data-location-map role="application" aria-label="Choose a post location on the map"></div>
            <p class="location-map-status" data-location-status aria-live="polite"><?= $latitude !== '' && $longitude !== '' ? 'Saved map point loaded. Drag the marker or click to adjust.' : 'Click the map or drag the marker to choose a location in the Philippines.' ?></p>
            <input type="hidden" name="<?= $escape($prefix) ?>_latitude" value="<?= $escape($latitude) ?>" data-location-latitude>
            <input type="hidden" name="<?= $escape($prefix) ?>_longitude" value="<?= $escape($longitude) ?>" data-location-longitude>
        <?php else: ?>
            <input type="hidden" name="<?= $escape($prefix) ?>_latitude" value="<?= $escape($latitude) ?>" data-location-latitude>
            <input type="hidden" name="<?= $escape($prefix) ?>_longitude" value="<?= $escape($longitude) ?>" data-location-longitude>
        <?php endif; ?>
    </section>
    <?php
}
            
