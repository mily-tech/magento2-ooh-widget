<?php
/**
 * Adds a test customer account (CUSTOMER_EMAIL / CUSTOMER_PASSWORD from dev/.env), for checking
 * My Orders.
 *
 * Run: docker compose -f dev/docker-compose.yml exec -u www-data php php /module/dev/seed-customer.php
 */
declare(strict_types=1);

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;

require '/var/www/html/app/bootstrap.php';

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objectManager->get(State::class)->setAreaCode('frontend');
$email = getenv('CUSTOMER_EMAIL') ?: 'kupac@example.com';

try {
    $objectManager->get(CustomerRepositoryInterface::class)->get($email);
    echo 'Customer ' . $email . ' exists.' . PHP_EOL;
    exit(0);
} catch (NoSuchEntityException $e) {
    // Create it below.
}

$customer = $objectManager->get(CustomerInterfaceFactory::class)->create()
    ->setEmail($email)
    ->setFirstname('Test')
    ->setLastname('Kupac')
    ->setWebsiteId(1)
    ->setStoreId(1);
$objectManager->get(AccountManagementInterface::class)
    ->createAccount($customer, getenv('CUSTOMER_PASSWORD') ?: 'MilyLocal123');

echo 'Customer ' . $email . ' created.' . PHP_EOL;
