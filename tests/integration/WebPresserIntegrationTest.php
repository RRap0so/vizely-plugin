<?php

namespace Vizely\Tests\Integration;

use WP_UnitTestCase;

/**
 * Integration tests for WebPresser Plugin.
 * 
 * These tests require WordPress and test the plugin's integration with WordPress.
 */
class VizelyIntegrationTest extends WP_UnitTestCase
{
    /**
     * Test that the WebPresser class exists and can be instantiated.
     */
    public function test_webpresser_class_exists(): void
    {
        $this->assertTrue(class_exists('WebPresser'));
    }
    
    /**
     * Test that WordPress hooks are properly registered.
     */
    public function test_wordpress_hooks_registered(): void
    {
        // Check if key filters are registered
        $this->assertGreaterThan(0, has_filter('wp_handle_upload'));
        $this->assertGreaterThan(0, has_filter('wp_generate_attachment_metadata'));
        $this->assertGreaterThan(0, has_filter('wp_get_attachment_image_src'));
        
        // Check if key actions are registered
        $this->assertGreaterThan(0, has_action('admin_notices'));
        $this->assertGreaterThan(0, has_action('init'));
    }
    
    /**
     * Test that plugin constants are available in WordPress context.
     */
    public function test_plugin_constants_in_wordpress(): void
    {
        $this->assertTrue(defined('VIZELY_VERSION'));
        $this->assertTrue(defined('VIZELY_PLUGIN_URL'));
        $this->assertTrue(defined('VIZELY_PLUGIN_PATH'));
        
        // Test that paths exist and are accessible
        $this->assertTrue(is_dir(VIZELY_PLUGIN_PATH));
        $this->assertNotEmpty(VIZELY_PLUGIN_URL);
    }
    
    /**
     * Test plugin activation.
     */
    public function test_plugin_activation(): void
    {
        // Simulate plugin activation
        do_action('activate_webpresser/webpresser.php');
        
        // Check that activation completed without errors
        $this->assertTrue(true); // If we get here, no fatal errors occurred
    }
    
    /**
     * Test that admin functions are available.
     */
    public function test_admin_functions_available(): void
    {
        // Check if admin-related functions exist
        $this->assertTrue(function_exists('add_action'));
        $this->assertTrue(function_exists('add_filter'));
        $this->assertTrue(function_exists('wp_upload_dir'));
        
        // Test upload directory accessibility
        $upload_dir = wp_upload_dir();
        $this->assertIsArray($upload_dir);
        $this->assertArrayHasKey('path', $upload_dir);
        $this->assertArrayHasKey('url', $upload_dir);
    }
    
    /**
     * Test image handling capabilities.
     */
    public function test_image_handling_functions(): void
    {
        // Check that required image functions are available
        $this->assertTrue(function_exists('wp_handle_upload'));
        $this->assertTrue(function_exists('wp_generate_attachment_metadata'));
        $this->assertTrue(function_exists('wp_get_attachment_image_src'));
        
        // Check GD library availability (required for image processing)
        $this->assertTrue(extension_loaded('gd'), 'GD extension is required for image processing');
    }
    
    /**
     * Test AJAX endpoints registration.
     */
    public function test_ajax_endpoints_registered(): void
    {
        // Check if AJAX actions are registered
        $this->assertGreaterThan(0, has_action('wp_ajax_webpresser_refresh_token'));
        $this->assertGreaterThan(0, has_action('wp_ajax_webpresser_test_convert'));
        $this->assertGreaterThan(0, has_action('wp_ajax_webpresser_mass_convert'));
    }
    
    /**
     * Test site health integration.
     */
    public function test_site_health_integration(): void
    {
        // Check if site health test filter is registered
        $this->assertGreaterThan(0, has_filter('site_status_tests'));
        
        // Test that site health functions are available (WordPress 5.2+)
        if (function_exists('get_site_status_tests')) {
            $this->assertTrue(true, 'Site Health API is available');
        } else {
            $this->markTestSkipped('Site Health API not available in this WordPress version');
        }
    }
}