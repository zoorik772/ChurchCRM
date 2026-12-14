<?php

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Plugins\Messenger\MessengerPlugin;
use ChurchCRM\Plugins\Messenger\MessengerSender;
use ChurchCRM\Plugins\Messenger\RecipientResolver;
use ChurchCRM\Slim\Middleware\CSRFMiddleware;
use ChurchCRM\Slim\Middleware\Request\Auth\EmailRoleAuthMiddleware;
use ChurchCRM\Slim\SlimUtils;
use ChurchCRM\view\PageHeader;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Routing\RouteCollectorProxy;
use Slim\Views\PhpRenderer;

// Get plugin instance
$plugin = MessengerPlugin::getInstance();
if ($plugin === null) {
    return;
}

/**
 * The people of the cart, read the same way the cart page reads them.
 *
 * @return int[]
 */
$cartPersonIds = static function (): array {
    $ids = array_map('intval', (array) ($_SESSION['aPeopleCart'] ?? []));

    return array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
};

// MVC Route - Send page (Email permission)
$app->get('/messenger/send', function (Request $request, Response $response) use ($plugin): Response {
    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    return $renderer->render($response, 'send.php', [
        'sRootPath' => SystemURLs::getRootPath(),
        'sPageTitle' => gettext('Messengers'),
        'sPageSubtitle' => gettext('Send one private message from the church bot to the people in the cart'),
        'aBreadcrumbs' => PageHeader::breadcrumbs([
            [gettext('People'), '/people/dashboard'],
            [gettext('Cart'), '/people/cart'],
            [gettext('Messengers')],
        ]),
        'channels' => $plugin->getChannelSummaries(),
        'isConfigured' => $plugin->isConfigured(),
        'maxRecipients' => RecipientResolver::MAX_RECIPIENTS,
    ]);
})->add(EmailRoleAuthMiddleware::class);

// API Routes (Email permission)
$app->group('/messenger/api', function (RouteCollectorProxy $group) use ($plugin, $cartPersonIds): void {
    // GET /plugins/messenger/api/state - cart members and how each of them is addressed
    $group->get('/state', function (Request $request, Response $response) use ($plugin, $cartPersonIds): Response {
        $resolver = new RecipientResolver();
        $channels = $plugin->getChannels();
        $bindings = $plugin->getBindings();
        $rows = $resolver->resolve($cartPersonIds());

        $people = [];
        foreach ($rows as $row) {
            $addresses = [];
            foreach ($channels as $channelId => $channel) {
                $raw = (string) ($row['values'][$channelId] ?? '');
                $resolved = MessengerSender::inspect($channel, $bindings[$channelId] ?? [], $raw);
                $addresses[$channelId] = [
                    'value' => $raw,
                    'status' => $resolved['status'],
                    'detail' => $resolved['detail'],
                ];
            }
            $people[] = [
                'personId' => $row['personId'],
                'name' => $row['name'],
                'addresses' => $addresses,
            ];
        }

        return SlimUtils::renderJSON($response, [
            'success' => true,
            'channels' => $plugin->getChannelSummaries(),
            'people' => $people,
            'missingFields' => $resolver->missingFields($rows),
        ]);
    });

    // POST /plugins/messenger/api/send - send the text to the cart and report the outcome
    $group->post('/send', function (Request $request, Response $response) use ($plugin, $cartPersonIds): Response {
        $body = (array) ($request->getParsedBody() ?? []);
        $text = trim((string) ($body['text'] ?? ''));
        $selected = array_values(array_filter((array) ($body['channels'] ?? []), 'is_string'));

        if ($text === '') {
            return SlimUtils::renderErrorJSON($response, gettext('Write the message text.'), [], 400);
        }
        if (mb_strlen($text) > 4000) {
            return SlimUtils::renderErrorJSON($response, gettext('The message is longer than 4000 characters.'), [], 400);
        }

        $channelIds = array_values(array_intersect(array_keys($plugin->getChannels()), $selected));
        if ($channelIds === []) {
            return SlimUtils::renderErrorJSON($response, gettext('Choose at least one messenger.'), [], 400);
        }
        if ($plugin->getReadyChannels($channelIds) === []) {
            return SlimUtils::renderErrorJSON($response, gettext('The chosen messengers have no bot token yet.'), [], 400);
        }

        $resolver = new RecipientResolver();
        $rows = $resolver->resolve($cartPersonIds());
        if ($rows === []) {
            return SlimUtils::renderErrorJSON($response, gettext('The cart is empty.'), [], 400);
        }

        $result = (new MessengerSender($plugin))->send($rows, $channelIds, $text);

        return SlimUtils::renderJSON($response, [
            'success' => true,
            'report' => $result['report'],
            'summary' => $result['summary'],
        ]);
    });

    // POST /plugins/messenger/api/bindings - read the chats that started the bot since the last check
    $group->post('/bindings', function (Request $request, Response $response) use ($plugin, $cartPersonIds): Response {
        $rows = (new RecipientResolver())->resolve($cartPersonIds());
        $result = $plugin->refreshBindings($rows);

        return SlimUtils::renderJSON($response, $result, $result['ok'] ? 200 : 400);
    });

    // POST /plugins/messenger/api/test - test the saved bot tokens
    $group->post('/test', function (Request $request, Response $response) use ($plugin): Response {
        $result = $plugin->testWithSettings([]);

        return SlimUtils::renderJSON($response, $result, $result['success'] ? 200 : 400);
    });
})->add(new CSRFMiddleware())->add(EmailRoleAuthMiddleware::class);

