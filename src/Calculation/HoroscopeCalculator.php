<?php

namespace Astro\Calculation;

use Astro\Entity\Horoscope;
use Astro\Ephemeris\SwissEphemeris;
use Astro\Helpers\Formatter;

class HoroscopeCalculator
{
    private PlanetCalculator $planetCalculator;
    private HouseCalculator $houseCalculator;
    private AspectCalculator $aspectCalculator;
    private HousePlanetMatcher $housePlanetMatcher;

    public function __construct(
        ?PlanetCalculator $planetCalculator = null,
        ?HouseCalculator $houseCalculator = null,
        ?AspectCalculator $aspectCalculator = null
    ) {
        $this->planetCalculator = $planetCalculator ?? new PlanetCalculator();
        $this->houseCalculator = $houseCalculator ?? new HouseCalculator();
        $this->aspectCalculator = $aspectCalculator ?? new AspectCalculator();
        $this->housePlanetMatcher = new HousePlanetMatcher();
    }

    public function calculate(Horoscope $horoscope): array
    {
        $utcTimestamp = $horoscope->getUtcTimestamp();
        $latitude = $horoscope->getLatitude();
        $longitude = $horoscope->getLongitude();

        $planetResult = $this->planetCalculator->calculateForTimestamp($utcTimestamp);

        // Koch is het enige huizensysteem (cursusbeleid). Ook een oude rij
        // met een ander stelsel wordt zo als Koch getekend.
        $houseResult = $this->houseCalculator->calculateByTimestamp(
            $utcTimestamp,
            $latitude,
            $longitude,
            HouseCalculator::HSYS_KOCH
        );

        $ascendant = $houseResult['ascmc']['ascendant']['longitude'];
        $moon = $planetResult['planets']['Moon']['longitude'] ?? 0;
        $sun = $planetResult['planets']['Sun']['longitude'] ?? 0;

        $planetResult['planets']['ParsFortuna'] = ParsFortuna::calculateWithSpeed(
            $ascendant,
            $moon,
            $sun
        );

        $planetsForAspects = [];
        foreach ($planetResult['planets'] as $name => $data) {
            if ($name === 'ParsFortuna') continue;
            if (isset($data['success']) && $data['success']) {
                $planetsForAspects[$name] = [
                    'longitude' => $data['longitude']
                ];
            }
        }
        $aspectResult = $this->aspectCalculator->calculate($planetsForAspects, $houseResult);

        $result = [
            'name' => $horoscope->getFullName(),
            'firstname' => $horoscope->getFirstname(),
            'infix' => $horoscope->getInfix(),
            'lastname' => $horoscope->getLastname(),
            'birth_date' => $horoscope->getBirthDate(),
            'offset' => $horoscope->getUtcOffset(),
            'source' => $horoscope->getOffsetSource(),
            'label' => $horoscope->getOffsetLabel(),
            'coords' => [
                'lat' => $horoscope->getLatitude(),
                'lng' => $horoscope->getLongitude()
            ],
            'address' => $this->stripPostcode($horoscope->getFormattedAddress() ?? $horoscope->getLocationName()),
            'location_name' => $horoscope->getLocationName(),
            'timezone' => $horoscope->getTimezoneId(),
            'planets' => $planetResult['planets'],
            'julian_day' => $planetResult['julian_day'],
            'houses' => $houseResult,
            'aspects' => $aspectResult,
            'local_timestamp' => $horoscope->getLocalTimestamp(),
            'utc_timestamp' => $utcTimestamp,
            'horoscope_id' => $horoscope->getId()
        ];

        return $result;
    }

    public function prepareWheelData(array $result): array
    {
        $planetsForWheel = $this->housePlanetMatcher->match(
            $result['planets'],
            $result['houses']['houses']
        );
        $houseCuspsForWheel = $this->housePlanetMatcher->extractHouseCusps(
            $result['houses']['houses']
        );

        return [
            'name' => $result['name'],
            'house_cusps' => $houseCuspsForWheel,
            'planets' => $planetsForWheel
        ];
    }

    private function stripPostcode(string $address): string
    {
        // NL: 1234 AB | BE: 1234
        return trim(preg_replace('/\s+/', ' ', preg_replace('/\d{4}\s?[A-Z]{2}|\d{4}/', '', $address)));
    }
}