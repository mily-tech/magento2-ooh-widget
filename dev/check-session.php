<?php
/**
 * Opens a widget session with the local shop's settings and prints the widget origin or the error code.
 * The embed URL (it holds the session token) is never printed.
 *
 * Run: docker compose -f dev/docker-compose.yml exec -u www-data php php /module/dev/check-session.php
 */
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Mily\OohWidget\Model\SessionClient;
use Mily\OohWidget\Model\SessionException;

require '/var/www/html/app/bootstrap.php';

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();

try {
    $embedUrl = $objectManager->get(SessionClient::class)->create('sr', 1);
    $parts = parse_url($embedUrl);
    echo 'OK, widget at ' . $parts['scheme'] . '://' . $parts['host'] . PHP_EOL;
} catch (SessionException $e) {
    echo 'FAILED: ' . $e->getErrorCode() . PHP_EOL;
    exit(1);
}
