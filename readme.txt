=== WebPresser ===
Contributors: webpresserteam
Tags: webp, image optimization, performance, compression, seo
Requires at least: 5.0
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatic WebP image conversion and optimization plugin for better website performance and SEO.

== Description ==

WebPresser automatically converts your JPEG and PNG images to WebP format, significantly reducing file sizes while maintaining image quality. This leads to faster page load times, better user experience, and improved SEO rankings.

= Key Features =

* **Automatic Conversion**: Converts images to WebP format on upload
* **Smart Serving**: Automatically serves WebP images to supported browsers
* **Quality Control**: Adjustable compression settings
* **Bulk Processing**: Convert existing images in batches (Premium)
* **Performance Monitoring**: Track space savings and conversion statistics
* **Site Health Integration**: Monitor plugin status from WordPress dashboard

= Freemium Model =

**Free Version:**
* Automatic WebP conversion for new uploads
* Standard quality (80%) compression
* Basic statistics and monitoring
* Site Health integration

**Premium Version:**
* High quality (90%) and lossless (100%) compression options
* Bulk conversion for existing images
* Priority support
* Advanced analytics

= How It Works =

1. **Upload**: When you upload an image, WebPresser automatically converts it to WebP
2. **Serve**: Compatible browsers receive the WebP version, others get the original
3. **Save**: Enjoy reduced bandwidth usage and faster loading times

= Requirements =

* WordPress 5.0 or higher
* PHP 7.4 or higher
* Active internet connection for API-based conversion
* Modern web server (Apache/Nginx)

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/webpresser` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress
3. The plugin will automatically register and configure itself on activation
4. Go to WebPresser settings to customize compression quality and other options

== Frequently Asked Questions ==

= Is WebP supported by all browsers? =

WebP is supported by all modern browsers including Chrome, Firefox, Safari, and Edge. For older browsers, the plugin automatically serves the original image format.

= Will this affect my existing images? =

No, your original images remain untouched. WebP versions are created alongside the originals, and the plugin intelligently serves the appropriate format.

= What happens if I deactivate the plugin? =

Your original images are always preserved. If you deactivate the plugin, your site will continue to work normally with the original image formats.

= Do I need technical knowledge to use this plugin? =

Not at all! WebPresser works automatically after activation. The settings page provides simple options for those who want to customize the behavior.

= Is there a file size limit? =

The free version can handle images up to 10MB. Premium users get higher limits and priority processing.

== Screenshots ==

1. Main settings page with account information and conversion options
2. Usage statistics showing space savings and conversion rates
3. Bulk conversion interface for existing images (Premium)
4. WebP serving status and browser compatibility check

== Changelog ==

= 1.0.0 =
* Initial release
* Automatic WebP conversion on upload
* Smart browser-based serving
* Quality control settings
* Site Health integration
* Basic statistics and monitoring
* Freemium model with premium features

== Upgrade Notice ==

= 1.0.0 =
Initial release of WebPresser - start optimizing your images today!

== Developer Information ==

= Hooks and Filters =

The plugin provides several hooks for developers:

* `webpresser_before_conversion` - Fired before image conversion
* `webpresser_after_conversion` - Fired after successful conversion
* `webpresser_conversion_failed` - Fired when conversion fails
* `webpresser_quality_override` - Filter to override quality settings

= API Integration =

WebPresser uses a secure API for image conversion with JWT token authentication and quota management.

== Support ==

For support, feature requests, or bug reports, please visit our [support forum](https://wordpress.org/support/plugin/webpresser/) or contact us directly.

== Privacy Policy ==

WebPresser processes images through our secure API for conversion purposes. No personal data is collected or stored. Images are processed securely and deleted immediately after conversion.