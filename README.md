# Vizely — WordPress Plugin

Automatically convert and serve WebP images on your WordPress site. Faster pages, better Core Web Vitals, higher SEO rankings.

## How it works

1. Install and activate the plugin
2. Every image you upload is automatically converted to WebP in the background
3. WebP is served to browsers that support it — older browsers get the original

## Requirements

- WordPress 5.8+
- PHP 7.4+
- A free [Vizely](https://vizely.net) account

## Installation

1. Download the latest release zip from [Releases](https://github.com/RRap0so/vizely-plugin/releases)
2. In WordPress admin go to **Plugins → Add New → Upload Plugin**
3. Upload the zip and click **Activate**
4. Go to **Settings → Vizely** and connect with your [vizely.net](https://vizely.net) account

## Features

- **Auto-convert on upload** — WebP files are generated automatically
- **Smart serving** — WebP for modern browsers, originals for older ones
- **Background jobs** — conversions run async via Action Scheduler, zero impact on upload speed
- **Free tier** — 10 conversions/month at no cost
- **Premium** — unlimited conversions at $9/month

## Development

```bash
# Install PHP dependencies
composer install

# Install JS dependencies
npm install

# Run unit tests
./vendor/bin/phpunit --config phpunit-unit.xml

# Run all tests (requires WordPress test environment)
./vendor/bin/phpunit
```

## License

GPL-2.0-or-later — see [LICENSE](LICENSE)
