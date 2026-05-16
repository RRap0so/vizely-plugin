<?php

namespace Vizely\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Brain\Monkey\Functions;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;

/**
 * Unit tests for WebPresser WebP deletion functionality.
 * 
 * These tests verify that deletion only affects WebPresser-generated files
 * and properly handles metadata cleanup.
 */
class WebpDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Brain\Monkey\setUp();
        
        // Mock WordPress functions
        Functions\when('wp_verify_nonce')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('wp_die')->alias(function($message) {
            throw new \Exception($message);
        });
        Functions\when('wp_send_json_error')->alias(function($data) {
            throw new \Exception(json_encode($data));
        });
        Functions\when('wp_send_json_success')->alias(function($data) {
            return json_encode($data);
        });
    }
    
    protected function tearDown(): void
    {
        \Brain\Monkey\tearDown();
        parent::tearDown();
    }
    
    /**
     * Mock implementation of get_all_tracked_webp_images function
     */
    private function mock_get_all_tracked_webp_images($tracked_metadata)
    {
        $webpresser_files = [];
        
        if (!is_array($tracked_metadata)) {
            return $webpresser_files;
        }
        
        foreach ($tracked_metadata as $webp_path => $metadata) {
            if (is_array($metadata) && isset($metadata['is_webpresser']) && $metadata['is_webpresser'] === 'yes') {
                $webpresser_files[] = $webp_path;
            }
        }
        
        return $webpresser_files;
    }
    
    /**
     * Mock implementation of is_webp_generated_by_plugin function
     */
    private function mock_is_webp_generated_by_plugin($webp_path, $tracked_metadata)
    {
        if (!is_array($tracked_metadata) || !isset($tracked_metadata[$webp_path])) {
            return false;
        }
        
        $metadata = $tracked_metadata[$webp_path];
        return is_array($metadata) && isset($metadata['is_webpresser']) && $metadata['is_webpresser'] === 'yes';
    }
    
    /**
     * Test that get_all_tracked_webp_images only returns WebPresser-generated files
     */
    public function test_get_all_tracked_webp_images_only_returns_webpresser_files(): void
    {
        // Mock tracked images metadata with mixed sources
        $tracked_metadata = [
            '/wp-content/uploads/2024/01/image1.webp' => [
                'is_webpresser' => 'yes',
                'generated_at' => '2024-01-01 12:00:00',
                'original_file' => '/wp-content/uploads/2024/01/image1.jpg'
            ],
            '/wp-content/uploads/2024/01/image2.webp' => [
                'is_webpresser' => 'no', // Not WebPresser generated
                'generated_at' => '2024-01-01 12:00:00'
            ],
            '/wp-content/uploads/2024/01/image3.webp' => [
                'is_webpresser' => 'yes',
                'generated_at' => '2024-01-01 12:00:00',
                'original_file' => '/wp-content/uploads/2024/01/image3.png'
            ]
        ];
        
        Functions\when('get_option')
            ->justReturn($tracked_metadata)
            ->whenHappen(function($option) {
                return $option === 'vizely_tracked_images';
            });
        
        // Include the main plugin file to get the function
        require_once __DIR__ . '/../../webpresser.php';
        
        $webpresser_files = get_all_tracked_webp_images();
        
        // Should only return WebPresser-generated files
        $this->assertCount(2, $webpresser_files);
        $this->assertContains('/wp-content/uploads/2024/01/image1.webp', $webpresser_files);
        $this->assertContains('/wp-content/uploads/2024/01/image3.webp', $webpresser_files);
        $this->assertNotContains('/wp-content/uploads/2024/01/image2.webp', $webpresser_files);
    }
    
    /**
     * Test that is_webp_generated_by_plugin correctly identifies WebPresser files
     */
    public function test_is_webp_generated_by_plugin_identification(): void
    {
        $metadata = [
            '/wp-content/uploads/2024/01/webpresser.webp' => [
                'is_webpresser' => 'yes',
                'generated_at' => '2024-01-01 12:00:00'
            ],
            '/wp-content/uploads/2024/01/other.webp' => [
                'is_webpresser' => 'no'
            ]
        ];
        
        Functions\when('get_option')
            ->justReturn($metadata)
            ->whenHappen(function($option) {
                return $option === 'vizely_tracked_images';
            });
        
        require_once __DIR__ . '/../../webpresser.php';
        
        // Test WebPresser-generated file
        $this->assertTrue(is_webp_generated_by_plugin('/wp-content/uploads/2024/01/webpresser.webp'));
        
        // Test non-WebPresser file
        $this->assertFalse(is_webp_generated_by_plugin('/wp-content/uploads/2024/01/other.webp'));
        
        // Test untracked file
        $this->assertFalse(is_webp_generated_by_plugin('/wp-content/uploads/2024/01/unknown.webp'));
    }
    
    /**
     * Test bulk deletion only deletes tracked WebPresser files
     */
    public function test_ajax_wipe_webp_only_deletes_tracked_files(): void
    {
        // Mock tracked WebPresser files
        $tracked_files = [
            '/wp-content/uploads/2024/01/image1.webp',
            '/wp-content/uploads/2024/01/image2.webp'
        ];
        
        $deleted_files = [];
        
        // Mock file operations
        Functions\when('file_exists')->justReturn(true);
        Functions\when('unlink')->alias(function($file) use (&$deleted_files) {
            $deleted_files[] = $file;
            return true;
        });
        
        // Mock get_all_tracked_webp_images to return our test files
        Functions\when('get_all_tracked_webp_images')->justReturn($tracked_files);
        
        // Mock option updates
        Functions\when('update_option')->justReturn(true);
        
        // Mock premium check
        Functions\when('vizely_is_premium')->justReturn(true);
        
        $_POST['nonce'] = 'valid_nonce';
        
        require_once __DIR__ . '/../../webpresser.php';
        
        // Call the deletion function
        ajax_wipe_webp();
        
        // Verify only tracked files were deleted
        $this->assertCount(2, $deleted_files);
        $this->assertContains('/wp-content/uploads/2024/01/image1.webp', $deleted_files);
        $this->assertContains('/wp-content/uploads/2024/01/image2.webp', $deleted_files);
    }
    
    /**
     * Test that deletion clears metadata properly
     */
    public function test_deletion_clears_metadata(): void
    {
        $updated_options = [];
        
        Functions\when('get_all_tracked_webp_images')->justReturn([
            '/wp-content/uploads/test.webp'
        ]);
        Functions\when('file_exists')->justReturn(true);
        Functions\when('unlink')->justReturn(true);
        Functions\when('vizely_is_premium')->justReturn(true);
        
        // Capture option updates
        Functions\when('update_option')->alias(function($option, $value) use (&$updated_options) {
            $updated_options[$option] = $value;
            return true;
        });
        
        $_POST['nonce'] = 'valid_nonce';
        
        require_once __DIR__ . '/../../webpresser.php';
        
        ajax_wipe_webp();
        
        // Verify metadata was cleared
        $this->assertArrayHasKey('vizely_tracked_images', $updated_options);
        $this->assertEquals([], $updated_options['vizely_tracked_images']);
    }
    
    /**
     * Test that non-existent files are handled gracefully
     */
    public function test_deletion_handles_missing_files(): void
    {
        $unlink_calls = [];
        
        Functions\when('get_all_tracked_webp_images')->justReturn([
            '/wp-content/uploads/exists.webp',
            '/wp-content/uploads/missing.webp'
        ]);
        
        // Mock file_exists to return false for missing file
        Functions\when('file_exists')->alias(function($file) {
            return $file !== '/wp-content/uploads/missing.webp';
        });
        
        Functions\when('unlink')->alias(function($file) use (&$unlink_calls) {
            $unlink_calls[] = $file;
            return true;
        });
        
        Functions\when('update_option')->justReturn(true);
        Functions\when('vizely_is_premium')->justReturn(true);
        
        $_POST['nonce'] = 'valid_nonce';
        
        require_once __DIR__ . '/../../webpresser.php';
        
        ajax_wipe_webp();
        
        // Should only try to delete existing files
        $this->assertCount(1, $unlink_calls);
        $this->assertContains('/wp-content/uploads/exists.webp', $unlink_calls);
        $this->assertNotContains('/wp-content/uploads/missing.webp', $unlink_calls);
    }
    
    /**
     * Test that attachment cleanup only deletes WebPresser files
     */
    public function test_cleanup_attachment_webps_only_deletes_webpresser_files(): void
    {
        $deleted_files = [];
        
        // Mock attachment data
        $attachment_file = '/wp-content/uploads/2024/01/image.jpg';
        $webp_file = '/wp-content/uploads/2024/01/image.webp';
        
        Functions\when('get_attached_file')->justReturn($attachment_file);
        Functions\when('wp_get_attachment_metadata')->justReturn([
            'file' => '2024/01/image.jpg',
            'sizes' => [
                'thumbnail' => ['file' => 'image-150x150.jpg'],
                'medium' => ['file' => 'image-300x200.jpg']
            ]
        ]);
        
        // Mock WebP path generation
        Functions\when('str_replace')->alias(function($search, $replace, $subject) {
            if (strpos($subject, '.jpg') !== false) {
                return str_replace('.jpg', '.webp', $subject);
            }
            return $subject;
        });
        
        // Mock file operations
        Functions\when('file_exists')->justReturn(true);
        Functions\when('unlink')->alias(function($file) use (&$deleted_files) {
            $deleted_files[] = $file;
            return true;
        });
        
        // Mock WebPresser file check - only main file is WebPresser generated
        Functions\when('is_webp_generated_by_plugin')->alias(function($file) {
            return $file === '/wp-content/uploads/2024/01/image.webp';
        });
        
        Functions\when('remove_webp_metadata')->justReturn(true);
        
        require_once __DIR__ . '/../../webpresser.php';
        
        // Call cleanup function
        cleanup_attachment_webps(123);
        
        // Should only delete the main WebPresser file, not thumbnails
        $this->assertCount(1, $deleted_files);
        $this->assertContains('/wp-content/uploads/2024/01/image.webp', $deleted_files);
    }
    
    /**
     * Test that deletion requires premium access
     */
    public function test_bulk_deletion_requires_premium(): void
    {
        Functions\when('vizely_is_premium')->justReturn(false);
        
        $_POST['nonce'] = 'valid_nonce';
        
        require_once __DIR__ . '/../../webpresser.php';
        
        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/premium/i');
        
        ajax_wipe_webp();
    }
    
    /**
     * Test that deletion requires valid nonce
     */
    public function test_deletion_requires_valid_nonce(): void
    {
        Functions\when('wp_verify_nonce')->justReturn(false);
        Functions\when('vizely_is_premium')->justReturn(true);
        
        $_POST['nonce'] = 'invalid_nonce';
        
        require_once __DIR__ . '/../../webpresser.php';
        
        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/security/i');
        
        ajax_wipe_webp();
    }
    
    /**
     * Test that metadata is properly structured for WebPresser files
     */
    public function test_webpresser_metadata_structure(): void
    {
        $test_metadata = [
            '/wp-content/uploads/test.webp' => [
                'is_webpresser' => 'yes',
                'generated_at' => '2024-01-01 12:00:00',
                'version' => '1.0.0',
                'original_file' => '/wp-content/uploads/test.jpg',
                'quality' => 80
            ]
        ];
        
        Functions\when('get_option')
            ->justReturn($test_metadata)
            ->whenHappen(function($option) {
                return $option === 'vizely_tracked_images';
            });
        
        require_once __DIR__ . '/../../webpresser.php';
        
        $this->assertTrue(is_webp_generated_by_plugin('/wp-content/uploads/test.webp'));
        
        $tracked_files = get_all_tracked_webp_images();
        $this->assertContains('/wp-content/uploads/test.webp', $tracked_files);
    }
}