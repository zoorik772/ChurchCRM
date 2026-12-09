<?php

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Plugins\IcalFeeds\IcalFeedsPlugin;
use ChurchCRM\Slim\Middleware\CSRFMiddleware;
use ChurchCRM\Slim\Middleware\Request\Auth\AdminRoleAuthMiddleware;
use ChurchCRM\view\PageHeader;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\PhpRenderer;

// The plugin page is admin-only: it is where the private links are entered.
$plugin = IcalFeedsPlugin::getInstance();
if ($plugin === null) {
    return;
}

$settingsUrl = static function (array $query = []): string {
    $url = SystemURLs::getRootPath() . '/plugins/ical-feeds';

    return $query === [] ? $url : $url . '?' . http_build_query($query);
};

$back = static fn (Response $response, array $query = []): Response => $response
    ->withStatus(302)
    ->withHeader('Location', $settingsUrl($query));

$app->get('/ical-feeds', function (Request $request, Response $response) use ($plugin): Response {
    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    return $renderer->render($response, 'settings.php', [
        'sRootPath' => SystemURLs::getRootPath(),
        'sPageTitle' => gettext('iCal Feeds'),
        'sPageSubtitle' => gettext('Read-only calendars built from the church private iCal links'),
        'aBreadcrumbs' => PageHeader::breadcrumbs([
            [gettext('Admin'), '/admin/'],
            [gettext('iCal Feeds')],
        ]),
        'feeds' => $plugin->getFeedRows(),
        'cacheProblem' => $plugin->getCacheProblem(),
        'cacheMinutes' => $plugin->getCacheMinutes(),
        'timeoutSeconds' => $plugin->getTimeoutSeconds(),
        'query' => (array) $request->getQueryParams(),
    ]);
})->add(AdminRoleAuthMiddleware::class);

$app->post('/ical-feeds/save', function (Request $request, Response $response) use ($plugin, $back): Response {
    $body = (array) $request->getParsedBody();

    if (is_numeric($body['cacheMinutes'] ?? null) && is_numeric($body['timeoutSeconds'] ?? null)) {
        $plugin->saveSettings((int) $body['cacheMinutes'], (int) $body['timeoutSeconds']);
    }

    // An empty field keeps the current list: the links are secret, so the page never shows them back.
    $rawList = trim((string) ($body['feeds'] ?? ''));
    if ($rawList === '') {
        return $back($response, ['saved' => 'settings']);
    }

    $result = $plugin->replaceFeeds($rawList);

    return $back($response, ['saved' => 'feeds', 'added' => $result['added'], 'skipped' => $result['skipped']]);
})->add(new CSRFMiddleware())->add(AdminRoleAuthMiddleware::class);

$app->post('/ical-feeds/feed', function (Request $request, Response $response) use ($plugin, $back): Response {
    $body = (array) $request->getParsedBody();
    $key = (string) ($body['key'] ?? '');

    switch ((string) ($body['action'] ?? '')) {
        case 'delete':
            return $back($response, ['deleted' => $plugin->deleteFeed($key) ? '1' : '0']);
        case 'refresh':
            return $back($response, ['refreshed' => $plugin->refresh($key) ? 'ok' : 'failed']);
        default:
            return $back($response);
    }
})->add(new CSRFMiddleware())->add(AdminRoleAuthMiddleware::class);
