# Shiplico for Shopware

[![CI](https://github.com/Shiplico/shiplico-shopware/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-shopware/actions/workflows/ci.yml)

This Shopware 6 plugin sends the paid orders of your shop to [Shiplico](https://github.com/Shiplico) and writes the tracking numbers in them.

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

The plugin checks the key. It then asks Shiplico to send the tracking numbers to the shop. If a sales channel has its own shop in Shiplico, choose this sales channel in the configuration and give its key.
