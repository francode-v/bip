<?php

declare(strict_types=1);

use BipSimple\Config;
use BipSimple\ConfigException;
use BipSimple\JsonStore;
use BipSimple\Request;
use BipSimple\Response;
use BipSimple\Server;

require_once __DIR__ . '/src/Exceptions.php';
require_once __DIR__ . '/src/Priority.php';
require_once __DIR__ . '/src/Config.php';
require_once __DIR__ . '/src/Message.php';
require_once __DIR__ . '/src/JsonStore.php';
require_once __DIR__ . '/src/IpMatcher.php';
require_once __DIR__ . '/src/Request.php';
require_once __DIR__ . '/src/Response.php';
require_once __DIR__ . '/src/Server.php';

try {
    $config = Config::load(__DIR__);
} catch (ConfigException $e) {
    Response::error(500, 'server misconfigured: ' . $e->getMessage())->send();
    exit;
}

$store = new JsonStore($config->messageFile);
$server = new Server($store, $config, __DIR__ . '/web/index.html');
$request = Request::fromGlobals(Server::MAX_MESSAGE_BODY_BYTES);
$response = $server->handle($request);
$response->send();
