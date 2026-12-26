# Shiplico for Shopware

[![CI](https://github.com/Shiplico/shiplico-shopware/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-shopware/actions/workflows/ci.yml)

This plugin connects a Shopware 6 shop to [Shiplico](https://github.com/Shiplico). It covers the two parts of a delivery:

- **At the checkout**: your buyers see the carriers of the shop, with the price for their address and the weight of their cart.
- **After the payment**: Shiplico gets the order, checks the address and makes the label. The tracking number arrives in the order. The buyer can choose a pickup point on a map.

## Requirements

- Shopware 6.7
- PHP 8.2 or later
- A shop in `https://`, to receive the tracking numbers
- A Shiplico plan that includes the API: Pro, Business or Scale

## Installation

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the plugin.
2. Open **API keys** and create a key.
3. Download `ShiplicoShopware.zip` from the [last release](https://github.com/Shiplico/shiplico-shopware/releases).
4. In the administration, open **Extensions > My extensions**, click **Upload extension** and choose the archive. Install the plugin, then activate it.
5. Open the configuration of the plugin, paste the key, then save.

The plugin checks the key. It then asks Shiplico to send the tracking numbers and the changes of the delivery modes to the shop. If a sales channel has its own shop in Shiplico, choose this sales channel in the configuration and give its key.

## Carriers at the checkout

You write the delivery modes once, in Shiplico: a name, a carrier, a delay, and a price for each country and weight. To show a mode in Shopware:

1. In Shiplico, open **Delivery modes** and create the mode.
2. In Shopware, open **Settings > Shipping** and create a shipping method, or open one that exists.
3. Under **Custom fields > Shiplico**, choose the delivery mode.
4. Give the shipping method to the sales channel, as for every other method.

Shopware asks for a price matrix in the shipping method. The plugin ignores this matrix when a delivery mode is chosen.

The price follows the country and the postal code of the buyer, the weight of the cart and the price of the products after the discounts. It includes the taxes, and Shopware calculates their amount. The checkout hides a mode that has no price for the country, that does not accept the weight, or that has another currency than the cart. A product without a weight counts as zero, so give a weight to every product.

The plugin keeps a copy of the modes for one day. When you change a mode in Shiplico, the shop reads the modes again after a few seconds. If Shiplico does not answer, the checkout uses the copy.

## After the payment

1. The payment of an order gets the status **Paid**. The plugin puts the order in the queue of Shopware, so the checkout never waits for Shiplico.
2. The worker of your shop sends the order. If Shiplico does not answer, the plugin tries again every 30 minutes.
3. Shiplico shows what is missing in the order, such as a phone number. You correct the address in the administration, and the plugin sends the order again.
4. You create the label in Shiplico. The plugin writes the tracking number and gives the delivery the status **Shipped**. The [flows](https://docs.shopware.com/en/shopware-6-en/settings/shop/flow-builder) of your shop tell the buyer.

A digital product is not sent. If a product has no weight, the order goes without a weight: the plugin never invents a weight. The number of a specimen label never arrives in the shop. If an order leaves in several parcels, only the first number goes to Shopware.

For a parcel that needs a customs declaration, the plugin also sends the products and their prices without the taxes. You type the customs code and the country of origin once for each product in Shiplico.

## Pickup points

The buyer chooses the point after the order, in a list and on a map. The block appears in the page that thanks the buyer and in the details of the order in the account. To use it:

1. In Shiplico, select a carrier with pickup points under **Carriers**: Mondial Relay, Chronopost or GLS.
2. In Shopware, create a shipping method, for example "Pickup point".
3. In Shiplico, create a delivery rule that links the name of this method to the service with pickup points.

The block appears only for the orders whose rule goes to a pickup point. The buyer can search with another postal code, and can change the point until you create the label or put the order in a batch. Its texts are in English, German and French.

The map comes from [OpenStreetMap](https://www.openstreetmap.org/copyright) and needs no key. OpenStreetMap receives the IP address of the buyer, so name it in the privacy policy of the shop. OpenStreetMap can block a shop with a lot of visits: such a shop types the address of another provider in the settings of the plugin. The map uses [Leaflet](https://leafletjs.com), under the BSD 2-Clause license.

A shop without the Storefront of Shopware has no block. Its own pages can call `/pickup-points` of the API of Shiplico from their server.

If another plugin of your shop already saves a pickup point, the block does not appear. Give the point to Shiplico with a listener:

```php
use Shiplico\Shopware\Event\OrderDescribed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class PickupPointListener
{
    public function __invoke(OrderDescribed $event): void
    {
        $event->data['pickupPoint'] = $event->order->getCustomFieldsValue('pickup_point');
        $event->data['pickupNetwork'] = 'mondial_relay';
    }
}
```

`pickupPoint` is the complete number, with its letters and leading zeros. `pickupNetwork` is `colissimo`, `mondial_relay`, `gls`, `dpd` or `chronopost`. The listener can change every field of the order. The page "API" of the Shiplico documentation lists the fields.

## Uninstallation

Uninstall the plugin and delete its data. The plugin then deletes the address that received the tracking numbers.

## Development

The tests need a Shopware project and a MySQL database. The first command creates the project:

```bash
bin/install-shop.sh /tmp/shop 6.7.17.1
export PROJECT_ROOT=/tmp/shop DATABASE_URL=mysql://root:root@127.0.0.1/shopware
/tmp/shop/vendor/bin/phpunit
/tmp/shop/vendor/bin/phpstan analyse --autoload-file /tmp/shop/vendor/autoload.php
```

Build the archive that the administration imports:

```bash
bin/package.sh
```

### Release

The commits follow [Conventional Commits](https://www.conventionalcommits.org/). To publish a version, merge `main` into `stable`:

```bash
git switch stable
git merge main
git push
```

GitHub runs the tests, then chooses the number from the commits: `fix` changes `0.0.1`, `feat` changes `0.1.0`, and `feat!` changes `1.0.0`. It writes the changelog and creates the release. Packagist reads the new version from its tag.

## License

This plugin is released under the [MIT license](LICENSE).
