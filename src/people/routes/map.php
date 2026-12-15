<?php

use ChurchCRM\dto\ChurchMetaData;
use ChurchCRM\dto\Classification;
use ChurchCRM\dto\SystemConfig;
use ChurchCRM\dto\SystemURLs;
use ChurchCRM\model\ChurchCRM\FamilyQuery;
use ChurchCRM\model\ChurchCRM\GroupQuery;
use ChurchCRM\model\ChurchCRM\ListOptionQuery;
use ChurchCRM\Service\FamilyService;
use ChurchCRM\view\PageHeader;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\PhpRenderer;

$app->get('/map', 'getMapView');
$app->get('/map/', 'getMapView');
$app->get('/map/neighbors', 'getMapNeighborsView');
$app->get('/map/neighbors/', 'getMapNeighborsView');

function getMapView(Request $request, Response $response, array $args): Response
{
    $params  = $request->getQueryParams();
    $groupId = isset($params['groupId']) ? (int) $params['groupId'] : null;

    // Colour palette indexed by classification ID (mod-wrapped for unknown IDs)
    $markerColors = [
        '#dc3545', // 0  unassigned — red
        '#0d6efd', // 1  blue
        '#198754', // 2  green
        '#fd7e14', // 3  orange
        '#6f42c1', // 4  purple
        '#0dcaf0', // 5  cyan
        '#ffc107', // 6  yellow
        '#d63384', // 7  pink
        '#20c997', // 8  teal
        '#6c757d', // 9  grey
    ];

    // Build legend — role-based when a group is specified, classification-based otherwise
    $legendType  = 'classifications';
    $groupName   = null;
    $legendTitle = gettext('Legend');

    $classificationLegendItems = [
        ['id' => 0, 'label' => gettext('Unassigned'), 'color' => $markerColors[0]],
    ];
    foreach (Classification::getAll() as $cls) {
        $classificationLegendItems[] = [
            'id'    => $cls->getOptionId(),
            'label' => $cls->getOptionName(),
            'color' => $markerColors[$cls->getOptionId() % count($markerColors)],
        ];
    }

    $groupTypeLegendItems = [
        ['id' => 0, 'label' => gettext('Unassigned'), 'color' => $markerColors[0]],
    ];
    foreach (ListOptionQuery::create()->filterById('3')->orderByOptionSequence()->find() as $groupType) {
        $typeId = (int) $groupType->getOptionId();
        $groupTypeLegendItems[] = [
            'id'    => $typeId,
            'label' => $groupType->getOptionName(),
            'color' => $markerColors[$typeId % count($markerColors)],
        ];
    }

    $legendItems = $classificationLegendItems;

    if ($groupId !== null && $groupId > 0) {
        $group = GroupQuery::create()->findPk($groupId);
        if ($group !== null) {
            $groupName   = $group->getName();
            $legendType  = 'roles';
            $legendTitle = gettext('Member Roles');
            $legendItems = [];
            $i = 0;
            foreach (ListOptionQuery::create()->filterById($group->getRoleListId())->orderByOptionSequence()->find() as $role) {
                $legendItems[] = [
                    'id'    => (int) $role->getOptionId(),
                    'label' => $role->getOptionName(),
                    'color' => $markerColors[$i % count($markerColors)],
                ];
                $i++;
            }
        }
    }

    // The map page shows families, people and groups as switchable layers.
    // A group map (groupId > 0) and the cart map (groupId = 0) keep one legend.
    $layers = null;
    if ($groupId === null) {
        $layers = [
            [
                'key'         => 'families',
                'label'       => gettext('Families'),
                'icon'        => 'fa-people-roof',
                'apiUrl'      => SystemURLs::getRootPath() . '/api/map/families',
                'legendType'  => 'classifications',
                'legendItems' => $classificationLegendItems,
            ],
            [
                'key'         => 'people',
                'label'       => gettext('People'),
                'icon'        => 'fa-user',
                'apiUrl'      => SystemURLs::getRootPath() . '/api/map/people',
                'legendType'  => 'classifications',
                'legendItems' => $classificationLegendItems,
            ],
            [
                'key'         => 'groups',
                'label'       => gettext('Groups'),
                'icon'        => 'fa-users',
                'apiUrl'      => SystemURLs::getRootPath() . '/api/map/groups',
                'legendType'  => 'groupTypes',
                'legendItems' => $groupTypeLegendItems,
            ],
        ];
    }

    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    $familyService = new FamilyService();
    $missingCoordinatesCount = $familyService->getMissingCoordinatesCount();

    $isCartMap = $groupName === null && $groupId !== null;

    $pageArgs = [
        'sRootPath'          => SystemURLs::getRootPath(),
        'sPageTitle'         => $groupName !== null ? gettext('Group Map') : gettext('Map'),
        'sPageSubtitle'      => $groupName !== null
            ? sprintf(gettext('Showing members of: %s'), $groupName)
            : ($isCartMap
                ? gettext('View all families on an interactive map')
                : gettext('Families, people and groups on one map')),
        'aBreadcrumbs'       => $groupName !== null
            ? PageHeader::breadcrumbs([
                [gettext('Groups'), '/groups/dashboard'],
                [gettext('Map')],
            ])
            : PageHeader::breadcrumbs([
                [gettext('Map')],
            ]),
        'sPageHeaderButtons' => PageHeader::buttons([
            ['label' => gettext('Find Neighbors'), 'url' => '/people/map/neighbors', 'icon' => 'fa-people-roof', 'adminOnly' => false],
            ['label' => gettext('Map Settings'), 'url' => '/admin/people#peopleMap', 'icon' => 'fa-sliders', 'adminOnly' => true],
            [
                'label'     => gettext('Update All Coordinates')
                    . ($missingCoordinatesCount > 0 ? ' (' . $missingCoordinatesCount . ')' : ''),
                'icon'      => 'fa-map-location-dot',
                'js'        => true,
                'id'        => 'geocodeAllBtn',
                'data'      => ['missing-count' => $missingCoordinatesCount],
                'adminOnly' => false,
                'editRecords' => true,
            ],
        ]),
        'mapConfig'        => [
            'churchLat'     => ChurchMetaData::getChurchLatitude(),
            'churchLng'     => ChurchMetaData::getChurchLongitude(),
            'churchName'    => ChurchMetaData::getChurchName(),
            'churchAddress' => ChurchMetaData::getChurchFullAddress(),
            'hasLocation'   => ChurchMetaData::hasChurchLocation(),
            'zoom'          => max(1, SystemConfig::getIntValue('iMapZoom') ?: 10),
            'groupId'       => $groupId,
            'groupName'     => $groupName,
            'legendType'    => $legendType,
            'legendTitle'   => $legendTitle,
            'apiUrl'        => SystemURLs::getRootPath() . '/api/map/families',
            'legendItems'   => $legendItems,
            'layers'        => $layers,
            'markerColors'  => $markerColors,
        ],
    ];

    return $renderer->render($response, 'map-view.php', $pageArgs);
}

function getMapNeighborsView(Request $request, Response $response, array $args): Response
{
    $params   = $request->getQueryParams();
    $familyId = isset($params['familyId']) ? (int) $params['familyId'] : 0;

    $families = FamilyQuery::create()
        ->filterByDateDeactivated(null)
        ->orderByName()
        ->find();

    $aClassificationName = [0 => gettext('Unassigned')];
    foreach (Classification::getAll() as $classification) {
        $aClassificationName[(int) $classification->getOptionId()] = $classification->getOptionName();
    }

    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    $pageArgs = [
        'sRootPath'      => SystemURLs::getRootPath(),
        'sPageTitle'     => gettext('Find Neighbors'),
        'sPageSubtitle'  => gettext('Find nearby families and add them to your cart'),
        'aBreadcrumbs'   => PageHeader::breadcrumbs([
            [gettext('People'), '/people/dashboard'],
            [gettext('Map'), '/people/map'],
            [gettext('Find Neighbors')],
        ]),
        'sPageHeaderButtons' => PageHeader::buttons([
            ['label' => gettext('Map'), 'url' => '/people/map', 'icon' => 'fa-map', 'adminOnly' => false],
        ]),
        'families'             => $families,
        'aClassificationName'  => $aClassificationName,
        'iFamily'              => $familyId,
        'apiUrl'               => SystemURLs::getRootPath() . '/api/map/neighbors',
        'distanceUnit'         => gettext(SystemConfig::getValue('sDistanceUnit')),
        'mapConfig'            => [
            'churchLat'   => ChurchMetaData::getChurchLatitude(),
            'churchLng'   => ChurchMetaData::getChurchLongitude(),
            'churchName'  => ChurchMetaData::getChurchName(),
            'zoom'        => max(1, SystemConfig::getIntValue('iMapZoom') ?: 10),
            'hasLocation' => ChurchMetaData::hasChurchLocation(),
        ],
    ];

    return $renderer->render($response, 'map-neighbors-view.php', $pageArgs);
}
