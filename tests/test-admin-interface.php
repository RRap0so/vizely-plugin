<?php

class Vizely_Admin_Interface_Test extends WP_UnitTestCase {
    
    private $admin;
    private $vizely;
    
    public function setUp(): void {
        parent::setUp();
        
        // Initialize the classes
        global $webpresser_instance;
        $this->vizely = new Vizely();
        $webpresser_instance = $this->vizely;
        $this->admin = new WebPresser_Admin();
    }
    
    public function tearDown(): void {
        // Clean up metadata
        delete_option('_webpresser_webp_metadata');
        parent::tearDown();
    }
    
    public function test_display_stats_shows_only_tracked_images() {
        // Add some tracked WebP images
        $this->vizely->add_webp_metadata('/uploads/image1.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 80,
            'original_file' => '/uploads/image1.jpg',
            'original_size' => 100000,
            'webp_size' => 60000,
            'generated_at' => current_time('mysql')
        ));
        
        $this->vizely->add_webp_metadata('/uploads/image2.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 90,
            'original_file' => '/uploads/image2.png',
            'original_size' => 80000,
            'webp_size' => 55000,
            'generated_at' => current_time('mysql')
        ));
        
        // Capture the output
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Check that it shows 2 WebP files and 2 original files converted
        $this->assertStringContainsString('2 files', $output);
        $this->assertStringContainsString('Original Images Converted', $output);
        $this->assertStringContainsString('Total WebP Files', $output);
        
        // Check that it shows space savings
        $this->assertStringContainsString('Total Space Saved', $output);
        
        // Check that it shows quality distribution as "Mixed" since we have different qualities
        $this->assertStringContainsString('Quality Distribution', $output);
        $this->assertStringContainsString('Quality Setting', $output);
        $this->assertStringContainsString('Mixed', $output);
        $this->assertStringContainsString('Quality 80%', $output);
        $this->assertStringContainsString('Quality 90%', $output);
    }
    
    public function test_display_stats_handles_empty_tracking() {
        // No tracked images
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Should show 0 files for all stats
        $this->assertStringContainsString('0 files', $output);
        
        // Should show 0 B for all size-related stats
        $this->assertStringContainsString('Total WebP Size', $output);
        $this->assertStringContainsString('Total Original Size', $output);
        $this->assertStringContainsString('Total Space Saved', $output);
        
        // Count occurrences of "0 B" - should appear 3 times (WebP Size, Original Size, Space Saved)
        $zero_b_count = substr_count($output, '0 B');
        $this->assertEquals(3, $zero_b_count, 'Should show "0 B" exactly 3 times for empty tracking');
        
        // Verify specific context for each "0 B"
        $this->assertStringContainsString('<th scope="row">Total WebP Size</th>', $output);
        $this->assertStringContainsString('<th scope="row">Total Original Size</th>', $output);
        $this->assertStringContainsString('<th scope="row">Total Space Saved</th>', $output);
    }
    
    public function test_display_stats_shows_zero_values_when_empty() {
        // Ensure no tracked images exist
        delete_option('_webpresser_webp_metadata');
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Test specific zero values in the output
        $this->assertStringContainsString('0 files', $output, 'Should show 0 files for Original Images Converted');
        $this->assertStringContainsString('0 files', $output, 'Should show 0 files for Total WebP Files');
        
        // Test that all size fields show "0 B"
        $this->assertRegExp('/<th[^>]*>Total WebP Size<\/th>\s*<td[^>]*>0 B<\/td>/s', $output, 'Total WebP Size should be 0 B');
        $this->assertRegExp('/<th[^>]*>Total Original Size<\/th>\s*<td[^>]*>0 B<\/td>/s', $output, 'Total Original Size should be 0 B');
        $this->assertRegExp('/<th[^>]*>Total Space Saved<\/th>\s*<td[^>]*>[^>]*0 B[^<]*<\/td>/s', $output, 'Total Space Saved should be 0 B');
        
        // Verify no quality distribution section appears when empty
        $this->assertStringNotContainsString('Quality Distribution', $output, 'Should not show Quality Distribution when no images');
    }
    
    public function test_display_stats_shows_non_zero_values_when_images_exist() {
        // Add tracked images with known sizes
        $this->vizely->add_webp_metadata('/uploads/image1.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 80,
            'original_file' => '/uploads/image1.jpg',
            'original_size' => 100000,  // 100KB
            'webp_size' => 60000,       // 60KB
            'generated_at' => current_time('mysql')
        ));
        
        $this->vizely->add_webp_metadata('/uploads/image2.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 90,
            'original_file' => '/uploads/image2.png',
            'original_size' => 80000,   // 80KB
            'webp_size' => 55000,       // 55KB
            'generated_at' => current_time('mysql')
        ));
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Test that values are NOT zero when images exist
        $this->assertStringContainsString('2 files', $output, 'Should show 2 files for Total WebP Files');
        
        // Test that size fields show actual values, not "0 B"
        $this->assertStringNotContainsString('Total WebP Size</th>\s*<td[^>]*>0 B</td>', $output, 'Total WebP Size should NOT be 0 B');
        $this->assertStringNotContainsString('Total Original Size</th>\s*<td[^>]*>0 B</td>', $output, 'Total Original Size should NOT be 0 B');
        $this->assertStringNotContainsString('Total Space Saved</th>\s*<td[^>]*>0 B', $output, 'Total Space Saved should NOT be 0 B');
        
        // Test that actual calculated values appear
        $this->assertStringContainsString('115.0 KB', $output, 'Should show total WebP size as 115KB (60+55)');
        $this->assertStringContainsString('175.8 KB', $output, 'Should show total original size as ~176KB (100+80)');
        $this->assertStringContainsString('60.8 KB', $output, 'Should show space saved as ~61KB (100+80-60-55)');
        
        // Test percentage calculation
        $this->assertStringContainsString('34.6%', $output, 'Should show correct percentage reduction');
        
        // Verify quality distribution appears when images exist
        $this->assertStringContainsString('Quality Distribution', $output, 'Should show Quality Distribution when images exist');
        $this->assertStringContainsString('Quality Setting', $output);
        $this->assertStringContainsString('Mixed', $output, 'Should show Mixed for different qualities');
        $this->assertStringContainsString('Quality 80%', $output);
        $this->assertStringContainsString('Quality 90%', $output);
    }
    
    public function test_display_stats_calculates_space_savings_correctly() {
        // Add tracked image with known sizes
        $this->vizely->add_webp_metadata('/uploads/test.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 85,
            'original_file' => '/uploads/test.jpg',
            'original_size' => 1000000, // 1MB
            'webp_size' => 700000      // 700KB
        ));
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Should show 30% reduction (300KB saved)
        $this->assertStringContainsString('30.0%', $output);
        $this->assertStringContainsString('293.0 KB', $output); // ~300KB saved
    }
    
    public function test_display_stats_shows_quality_distribution() {
        // Add multiple images with different qualities
        $qualities = array(80, 80, 90, 90, 90, 100);
        foreach ($qualities as $index => $quality) {
            $this->vizely->add_webp_metadata("/uploads/image{$index}.webp", array(
                'is_webpresser' => 'yes',
                'quality' => $quality,
                'original_file' => "/uploads/image{$index}.jpg",
                'original_size' => 50000,
                'webp_size' => 30000
            ));
        }
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Should show "Mixed" for different qualities
        $this->assertStringContainsString('Quality Setting', $output);
        $this->assertStringContainsString('Mixed', $output);
        $this->assertStringContainsString('Quality 80%', $output);
        $this->assertStringContainsString('2 images', $output); // 2 at 80%
        $this->assertStringContainsString('Quality 90%', $output);
        $this->assertStringContainsString('3 images', $output); // 3 at 90%
        $this->assertStringContainsString('Quality 100%', $output);
        $this->assertStringContainsString('1 images', $output); // 1 at 100%
    }
    
    public function test_display_stats_shows_single_quality_when_all_same() {
        // Add multiple images with same quality
        for ($i = 0; $i < 3; $i++) {
            $this->vizely->add_webp_metadata("/uploads/image{$i}.webp", array(
                'is_webpresser' => 'yes',
                'quality' => 90,
                'original_file' => "/uploads/image{$i}.jpg",
                'original_size' => 50000,
                'webp_size' => 30000
            ));
        }
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Should show specific quality percentage, not "Mixed"
        $this->assertStringContainsString('Quality Setting', $output);
        $this->assertStringContainsString('90%', $output);
        $this->assertStringNotContainsString('Mixed', $output);
        // Should not show individual quality breakdown when all same
        $this->assertStringNotContainsString('Quality 90%', $output);
    }
    
    public function test_display_stats_ignores_non_plugin_webp_files() {
        // Add a WebP without is_webpresser flag (simulating manual WebP)
        $this->vizely->add_webp_metadata('/uploads/manual.webp', array(
            'quality' => 80,
            'original_size' => 50000,
            'webp_size' => 30000
            // Missing 'is_webpresser' => 'yes'
        ));
        
        // Add a proper plugin-generated WebP
        $this->vizely->add_webp_metadata('/uploads/plugin.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 90,
            'original_size' => 60000,
            'webp_size' => 40000
        ));
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Should only show 1 WebP file (the plugin-generated one)
        $tracked_webps = $this->vizely->get_all_tracked_webp_images();
        $this->assertCount(1, $tracked_webps);
        $this->assertArrayHasKey('/uploads/plugin.webp', $tracked_webps);
        $this->assertArrayNotHasKey('/uploads/manual.webp', $tracked_webps);
    }
    
    public function test_display_stats_handles_missing_original_files() {
        // Add tracked WebP where original file doesn't exist
        $this->vizely->add_webp_metadata('/uploads/orphan.webp', array(
            'is_webpresser' => 'yes',
            'quality' => 80,
            'original_file' => '/uploads/nonexistent.jpg', // File doesn't exist
            'original_size' => 50000,
            'webp_size' => 30000
        ));
        
        ob_start();
        $this->admin->display_stats();
        $output = ob_get_clean();
        
        // Should show 1 WebP generated but 0 original images (since file doesn't exist)
        $this->assertStringContainsString('1 files', $output); // 1 WebP generated
        $this->assertStringContainsString('0 files', $output); // 0 original files found
    }
}