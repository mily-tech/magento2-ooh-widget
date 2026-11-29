<?php
/**
 * Adds one in-stock product, so the local shop has something to check out.
 *
 * Run: docker compose -f dev/docker-compose.yml exec -u www-data php php /module/dev/seed-product.php
 */
declare(strict_types=1);

use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;

require '/var/www/html/app/bootstrap.php';

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objectManager->get(State::class)->setAreaCode('adminhtml');
$repository = $objectManager->get(ProductRepositoryInterface::class);

try {
    $repository->get('mily-test');
    echo 'Product mily-test exists.' . PHP_EOL;
    exit(0);
} catch (NoSuchEntityException $e) {
    // Create it below.
}

$product = $objectManager->get(ProductInterfaceFactory::class)->create();
$product->setSku('mily-test')
    ->setName('Mily test product')
    ->setUrlKey('mily-test-product')
    ->setAttributeSetId(4)
    ->setTypeId(Type::TYPE_SIMPLE)
    ->setPrice(1000)
    ->setWeight(1)
    ->setVisibility(Visibility::VISIBILITY_BOTH)
    ->setStatus(Status::STATUS_ENABLED)
    ->setWebsiteIds([1])
    ->setStockData(['qty' => 1000, 'is_in_stock' => 1, 'use_config_manage_stock' => 1]);
$repository->save($product);

echo 'Product mily-test created: ' . getenv('BASE_URL') . 'mily-test-product.html' . PHP_EOL;
