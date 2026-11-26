<?php

namespace Astro\Calculation;

/**
 * Bouwt de zelfstandige gegevensset voor één wieltekening uit een
 * berekeningsresultaat. Geen namen of e-mailadressen: alleen wat het
 * beeld en de herkomstregel nodig hebben.
 */
class WheelChartBuilder
{
    private HousePlanetMatcher $matcher;

    public function __construct(?HousePlanetMatcher $matcher = null)
    {
        $this->matcher = $matcher ?? new HousePlanetMatcher();
    }

    public function build(array $result): array
    {
        $houses = $result['houses']['houses'] ?? [];
        $houseCusps = $this->matcher->extractHouseCusps($houses);
        $planets = $this->matcher->match($result['planets'] ?? [], $houses);

        $localTimestamp = (int) ($result['local_timestamp'] ?? 0);
        $birthDate = $localTimestamp > 0
            ? date('Y-m-d', $localTimestamp)
            : (string) ($result['birth_date'] ?? '');
        $birthTime = $localTimestamp > 0 ? date('H:i:s', $localTimestamp) : '';

        return [
            'version' => 1,
            'house_system' => $result['houses']['system'] ?? HouseCalculator::HSYS_KOCH,
            'house_system_name' => $result['houses']['systemName'] ?? 'Koch',
            'house_cusps' => $houseCusps,
            'planets' => $planets,
            'birth_date' => $birthDate,
            'birth_time' => $birthTime,
            'location_name' => $result['location_name'] ?? '',
            'latitude' => (float) ($result['coords']['lat'] ?? 0),
            'longitude' => (float) ($result['coords']['lng'] ?? 0),
            'offset_label' => $result['label'] ?? '',
        ];
    }
}
