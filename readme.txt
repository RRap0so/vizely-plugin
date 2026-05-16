=== Vizely — WebP Image Optimization ===
Contributors: vizely
Tags: webp, image optimization, performance, compression, seo
Requires at least: 5.8
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically convert and serve WebP images on your WordPress site. Faster pages, better Core Web Vitals, higher SEO rankings.

== Description ==

Vizely converts your JPEG and PNG images to WebP format automatically on upload, then serves the right format to each browser. Modern browsers get the smaller WebP file — older ones get the original. No manual work, no configuration required.

= Key Features =

* **Auto-convert on upload** — WebP files are generated in the background via Action Scheduler
* **Smart browser serving** — WebP for Chrome, Firefox, Edge, and Safari 14+; originals for everything else
* **Quality control** — Adjustable compression (default 80%)
* **Bulk conversion** — Convert your existing media library (Premium)
* **Zero downtime** — Original images are always preserved; deactivating the plugin restores normal behavior instantly
* **Site Health integration** — Monitor plugin status from the WordPress dashboard

= Free vs Premium =

**Free — no account required for basic use:**

* 10 conversions per month
* Automatic WebP conversion on upload
* Smart browser-based serving
* Standard quality (80%) compression

**Premium ($9/month):**

* Unlimited conversions
* Bulk convert existing images
* High quality (90%) and lossless options
* Priority support

= How It Works =

1. Upload an image to your WordPress media library
2. Vizely sends it to the conversion API and saves the `.webp` file alongside the original
3. When a visitor loads a page, Vizely detects their browser and serves the appropriate format

= Requirements =

* WordPress 5.8+
* PHP 7.4+
* A free account at [vizely.net](https://vizely.net)

== Installation ==

= From the WordPress Plugin Directory =

1. Go to **Plugins → Add New** in your WordPress admin
2. Search for **Vizely**
3. Click **Install Now**, then **Activate**

= Manual Installation =

1. Download the zip from [github.com/RRap0so/vizely-plugin](https://github.com/RRap0so/vizely-plugin/releases)
2. Go to **Plugins → Add New → Upload Plugin**
3. Upload the zip and click **Activate**

= First-time Setup =

1. After activation, go to **Settings → Vizely**
2. Create a free account at [vizely.net](https://vizely.net) or log in
3. The plugin connects automatically — no API keys to copy

== Frequently Asked Questions ==

= Do I need to sign up for an account? =

Yes, a free account at [vizely.net](https://vizely.net) is required for conversion. The free plan includes 10 conversions per month at no cost.

= Will this affect my existing images? =

No. Your original images are never modified. WebP versions are created alongside them. If you deactivate the plugin your site continues to work with the originals.

= Is WebP supported by all browsers? =

WebP is supported by all modern browsers: Chrome, Firefox, Edge, Opera, and Safari 14+. For older browsers Vizely automatically falls back to the original format.

= What happens when I hit the free plan limit? =

New uploads will not be converted until the next monthly reset. Existing converted images continue to be served as WebP. You can upgrade to Premium for unlimited conversions.

= Is my image data private? =

Images are sent to the Vizely API over HTTPS for conversion and are deleted immediately after the WebP file is returned. No image data is retained on our servers.

== Screenshots ==

1. Settings page showing account status and conversion options
2. Usage dashboard with monthly quota and statistics
3. Bulk conversion interface for existing media (Premium)

== Changelog ==

= 1.0.0 =
* Initial release
* Automatic WebP conversion on upload via Action Scheduler
* Smart browser-based WebP serving
* Adjustable compression quality
* Free (10/month) and Premium (unlimited) tiers
* Site Health integration

== Upgrade Notice ==

= 1.0.0 =
Initial release — install and activate to start serving WebP images automatically.

== Privacy Policy ==

Vizely sends images to the Vizely API (vizely.net) over HTTPS for conversion. Images are deleted from our servers immediately after conversion. No personal data or metadata is collected. See [vizely.net/privacy](https://vizely.net/privacy) for the full policy.
