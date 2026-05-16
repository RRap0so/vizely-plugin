<?php

class Vizely_Image_Serving_Test extends WP_UnitTestCase {
    
    private $vizely;
    
    public function setUp(): void {
        parent::setUp();
        $this->vizely = new Vizely();
        
        // Mock browser support for WebP
        $_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8';
        
        // Enable WebP serving
        update_option('vizely_serve_webp', '1');
    }
    
    public function tearDown(): void {
        // Clean up metadata
        delete_option('_webpresser_webp_metadata');
        delete_option('vizely_serve_webp');
        
        parent::tearDown();
    }
    
    public function test_serve_webp_only_serves_plugin_generated_files() {
        $upload_dir = wp_upload_dir();
        $original_url = $upload_dir['baseurl'] . '/test-image.jpg';
        $webp_url = $upload_dir['baseurl'] . '/test-image.webp';
        $webp_path = $upload_dir['basedir'] . '/test-image.webp';
        
        // Create a fake WebP file
        file_put_contents($webp_path, 'fake webp data');
        
        // Test without metadata (should NOT serve WebP)
        $image = array($original_url, 800, 600, false);
        $result = $this->vizely->serve_webp($image, 123, 'full', false);
        $this->assertEquals($original_url, $result[0], 'Should not serve WebP without plugin metadata');
        
        // Add plugin metadata
        $this->vizely->add_webp_metadata($webp_path, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test with metadata (should serve WebP)
        $result = $this->vizely->serve_webp($image, 123, 'full', false);
        $this->assertEquals($webp_url, $result[0], 'Should serve WebP with plugin metadata');
        
        // Clean up
        unlink($webp_path);
    }
    
    public function test_serve_webp_url_only_serves_plugin_generated_files() {
        $upload_dir = wp_upload_dir();
        $original_url = $upload_dir['baseurl'] . '/test-image.jpg';
        $webp_url = $upload_dir['baseurl'] . '/test-image.webp';
        $webp_path = $upload_dir['basedir'] . '/test-image.webp';
        
        // Create a fake WebP file
        file_put_contents($webp_path, 'fake webp data');
        
        // Test without metadata (should NOT serve WebP)
        $result = $this->vizely->serve_webp_url($original_url, 123);
        $this->assertEquals($original_url, $result, 'Should not serve WebP URL without plugin metadata');
        
        // Add plugin metadata
        $this->vizely->add_webp_metadata($webp_path, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test with metadata (should serve WebP)
        $result = $this->vizely->serve_webp_url($original_url, 123);
        $this->assertEquals($webp_url, $result, 'Should serve WebP URL with plugin metadata');
        
        // Clean up
        unlink($webp_path);
    }
    
    public function test_serve_webp_srcset_only_serves_plugin_generated_files() {
        $upload_dir = wp_upload_dir();
        
        $sources = array(
            '800' => array(
                'url' => $upload_dir['baseurl'] . '/test-image.jpg',
                'descriptor' => '800w'
            ),
            '1200' => array(
                'url' => $upload_dir['baseurl'] . '/test-large.jpg',
                'descriptor' => '1200w'
            )
        );
        
        $webp_path_1 = $upload_dir['basedir'] . '/test-image.webp';
        $webp_path_2 = $upload_dir['basedir'] . '/test-large.webp';
        
        // Create fake WebP files
        file_put_contents($webp_path_1, 'fake webp data');
        file_put_contents($webp_path_2, 'fake webp data');
        
        // Test without metadata (should NOT serve WebP)
        $result = $this->vizely->serve_webp_srcset($sources, array(), '', array(), 123);
        $this->assertEquals($upload_dir['baseurl'] . '/test-image.jpg', $result['800']['url']);
        $this->assertEquals($upload_dir['baseurl'] . '/test-large.jpg', $result['1200']['url']);
        
        // Add plugin metadata for first image only
        $this->vizely->add_webp_metadata($webp_path_1, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test with partial metadata (should serve WebP only for tracked image)
        $result = $this->vizely->serve_webp_srcset($sources, array(), '', array(), 123);
        $this->assertEquals($upload_dir['baseurl'] . '/test-image.webp', $result['800']['url']);
        $this->assertEquals($upload_dir['baseurl'] . '/test-large.jpg', $result['1200']['url']);
        
        // Clean up
        unlink($webp_path_1);
        unlink($webp_path_2);
    }
    
    public function test_replace_images_in_html_only_serves_plugin_generated_files() {
        $upload_dir = wp_upload_dir();
        $original_url = $upload_dir['baseurl'] . '/test-image.jpg';
        $webp_url = $upload_dir['baseurl'] . '/test-image.webp';
        $webp_path = $upload_dir['basedir'] . '/test-image.webp';
        
        $html = '<img src="' . $original_url . '" alt="Test">';
        
        // Create a fake WebP file
        file_put_contents($webp_path, 'fake webp data');
        
        // Test without metadata (should NOT replace)
        $result = $this->vizely->replace_images_in_html($html);
        $this->assertStringContainsString($original_url, $result);
        $this->assertStringNotContainsString($webp_url, $result);
        
        // Add plugin metadata
        $this->vizely->add_webp_metadata($webp_path, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test with metadata (should replace)
        $result = $this->vizely->replace_images_in_html($html);
        $this->assertStringNotContainsString($original_url, $result);
        $this->assertStringContainsString($webp_url, $result);
        
        // Clean up
        unlink($webp_path);
    }
    
    public function test_is_webp_generated_by_plugin_url_method() {
        $upload_dir = wp_upload_dir();
        $webp_url = $upload_dir['baseurl'] . '/test-image.webp';
        $webp_path = $upload_dir['basedir'] . '/test-image.webp';
        
        // Test non-existent metadata
        $this->assertFalse($this->vizely->is_webp_generated_by_plugin_url($webp_url));
        
        // Add plugin metadata
        $this->vizely->add_webp_metadata($webp_path, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test with plugin metadata
        $this->assertTrue($this->vizely->is_webp_generated_by_plugin_url($webp_url));
        
        // Test with non-plugin metadata
        $this->vizely->add_webp_metadata($webp_path, array(
            'quality' => 80
            // Missing 'is_webpresser' => 'yes'
        ));
        
        $this->assertFalse($this->vizely->is_webp_generated_by_plugin_url($webp_url));
    }
    
    public function test_serve_webp_direct_only_serves_plugin_generated_files() {
        $upload_dir = wp_upload_dir();
        $webp_path = $upload_dir['basedir'] . '/test-image.webp';
        
        // Create a fake WebP file
        file_put_contents($webp_path, 'fake webp data');
        
        // Mock $_SERVER variables for direct serving
        $_SERVER['REQUEST_URI'] = '/wp-content/uploads/test-image.jpg';
        $_SERVER['DOCUMENT_ROOT'] = rtrim($upload_dir['basedir'], '/wp-content/uploads');
        
        // Test without metadata (should not serve directly)
        ob_start();
        $this->vizely->serve_webp_direct();
        $output = ob_get_clean();
        
        // Should not output anything (file not served)
        $this->assertEmpty($output);
        
        // Add plugin metadata
        $this->vizely->add_webp_metadata($webp_path, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test with metadata - this would normally serve the file and exit,
        // but we can't test the exit() in unit tests, so we just verify
        // the logic path would be taken by checking the metadata
        $this->assertTrue($this->vizely->is_webp_generated_by_plugin($webp_path));
        
        // Clean up
        unlink($webp_path);
    }
    
    public function test_webp_serving_disabled_setting() {
        // Disable WebP serving
        update_option('vizely_serve_webp', '0');
        
        $upload_dir = wp_upload_dir();
        $original_url = $upload_dir['baseurl'] . '/test-image.jpg';
        $webp_path = $upload_dir['basedir'] . '/test-image.webp';
        
        // Create a fake WebP file with plugin metadata
        file_put_contents($webp_path, 'fake webp data');
        $this->vizely->add_webp_metadata($webp_path, array(
            'is_webpresser' => 'yes',
            'quality' => 80
        ));
        
        // Test that WebP is NOT served when setting is disabled
        $image = array($original_url, 800, 600, false);
        $result = $this->vizely->serve_webp($image, 123, 'full', false);
        $this->assertEquals($original_url, $result[0], 'Should not serve WebP when setting is disabled');
        
        // Clean up
        unlink($webp_path);
    }
}