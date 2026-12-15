<?php

declare(strict_types=1);

use ChurchCRM\model\ChurchCRM\Group;
use Tester\Assert;

require dirname(__DIR__, 2) . '/bootstrap.php';

$group = new Group();
$group->setAddress1('1 Church Street');
$group->setCity('Springfield');
Assert::same('1 Church Street, Springfield', $group->getAddress());
Assert::true($group->hasAddress());

$streetOnly = new Group();
$streetOnly->setAddress1('2 Chapel Lane');
$streetOnly->setCity('   ');
Assert::same('2 Chapel Lane', $streetOnly->getAddress(), 'a blank city is not joined with a comma');

$empty = new Group();
Assert::false($empty->hasAddress());
Assert::same('', $empty->getAddress());
Assert::same('', $empty->getDirectionsUrl(), 'no address and no coordinates: no directions link');

Assert::same(Group::GEOCODE_UNTRIED, $group->getGeocodeStatus());
$group->recordGeocode(['Latitude' => 40.5, 'Longitude' => -75.25]);
Assert::same(Group::GEOCODE_FOUND, $group->getGeocodeStatus());
Assert::same(
    'https://www.google.com/maps/dir/?api=1&destination=40.5,-75.25',
    $group->getDirectionsUrl(),
    'saved coordinates drive the directions link'
);

$notFound = new Group();
$notFound->setAddress1('3 Nowhere Road');
$notFound->setCity('Nowhere');
$notFound->recordGeocode(null);
Assert::same(Group::GEOCODE_NOT_FOUND, $notFound->getGeocodeStatus());
Assert::same(
    'https://www.google.com/maps/dir/?api=1&destination=3+Nowhere+Road%2C+Nowhere',
    $notFound->getDirectionsUrl(),
    'without coordinates the directions link falls back to the address text'
);
