<?php

namespace Vizely\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WebPresser\Utils\ImageUtilities;

/**
 * Unit tests for WebPresser ImageUtilities.
 * 
 * These tests don't require WordPress and test isolated functionality.
 */
class ImageUtilitiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Brain\Monkey\setUp();
    }
    
    protected function tearDown(): void
    {
        \Brain\Monkey\tearDown();
        parent::tearDown();
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::formatBytes
     */
    public function test_format_bytes_zero(): void
    {
        $this->assertEquals('0 B', ImageUtilities::formatBytes(0));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::formatBytes
     */
    public function test_format_bytes_basic_units(): void
    {
        $this->assertEquals('500 B', ImageUtilities::formatBytes(500));
        $this->assertEquals('1 KB', ImageUtilities::formatBytes(1024));
        $this->assertEquals('1 MB', ImageUtilities::formatBytes(1024 * 1024));
        $this->assertEquals('1 GB', ImageUtilities::formatBytes(1024 * 1024 * 1024));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::formatBytes
     */
    public function test_format_bytes_precision(): void
    {
        $this->assertEquals('1.5 KB', ImageUtilities::formatBytes(1536, 1));
        $this->assertEquals('1.5 KB', ImageUtilities::formatBytes(1536, 2));
        $this->assertEquals('2.75 MB', ImageUtilities::formatBytes(2883584, 2)); // 2.75 * 1024 * 1024
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::isValidImageExtension
     */
    public function test_valid_image_extensions(): void
    {
        $this->assertTrue(ImageUtilities::isValidImageExtension('test.jpg'));
        $this->assertTrue(ImageUtilities::isValidImageExtension('test.JPEG'));
        $this->assertTrue(ImageUtilities::isValidImageExtension('image.png'));
        $this->assertTrue(ImageUtilities::isValidImageExtension('image.gif'));
        $this->assertTrue(ImageUtilities::isValidImageExtension('image.webp'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::isValidImageExtension
     */
    public function test_invalid_image_extensions(): void
    {
        $this->assertFalse(ImageUtilities::isValidImageExtension('document.pdf'));
        $this->assertFalse(ImageUtilities::isValidImageExtension('script.php'));
        $this->assertFalse(ImageUtilities::isValidImageExtension('video.mp4'));
        $this->assertFalse(ImageUtilities::isValidImageExtension('noextension'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::isConvertibleMimeType
     */
    public function test_convertible_mime_types(): void
    {
        $this->assertTrue(ImageUtilities::isConvertibleMimeType('image/jpeg'));
        $this->assertTrue(ImageUtilities::isConvertibleMimeType('image/jpg'));
        $this->assertTrue(ImageUtilities::isConvertibleMimeType('image/png'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::isConvertibleMimeType
     */
    public function test_non_convertible_mime_types(): void
    {
        $this->assertFalse(ImageUtilities::isConvertibleMimeType('image/gif'));
        $this->assertFalse(ImageUtilities::isConvertibleMimeType('image/webp'));
        $this->assertFalse(ImageUtilities::isConvertibleMimeType('application/pdf'));
        $this->assertFalse(ImageUtilities::isConvertibleMimeType('text/plain'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::generateWebpPath
     */
    public function test_generate_webp_path(): void
    {
        $this->assertEquals('/path/image.webp', ImageUtilities::generateWebpPath('/path/image.jpg'));
        $this->assertEquals('/path/image.webp', ImageUtilities::generateWebpPath('/path/image.jpeg'));
        $this->assertEquals('/path/image.webp', ImageUtilities::generateWebpPath('/path/image.png'));
        $this->assertEquals('/path/image.webp', ImageUtilities::generateWebpPath('/path/image.PNG'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::calculateSpaceSavings
     */
    public function test_calculate_space_savings(): void
    {
        $this->assertEquals(50.0, ImageUtilities::calculateSpaceSavings(1000, 500));
        $this->assertEquals(75.0, ImageUtilities::calculateSpaceSavings(1000, 250));
        $this->assertEquals(0.0, ImageUtilities::calculateSpaceSavings(0, 100));
        $this->assertEquals(0.0, ImageUtilities::calculateSpaceSavings(1000, 1000));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::calculateSpaceSavings
     */
    public function test_calculate_space_savings_negative_input(): void
    {
        $this->assertEquals(0.0, ImageUtilities::calculateSpaceSavings(-100, 50));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::determineOptimalQuality
     */
    public function test_determine_optimal_quality(): void
    {
        $this->assertEquals(80, ImageUtilities::determineOptimalQuality('/path/test.jpg', 1024));
        $this->assertEquals(90, ImageUtilities::determineOptimalQuality('/path/test.png', 2048, 90));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::validateQuality
     */
    public function test_validate_quality(): void
    {
        $this->assertEquals(80, ImageUtilities::validateQuality(80));
        $this->assertEquals(100, ImageUtilities::validateQuality(150)); // Capped at 100
        $this->assertEquals(1, ImageUtilities::validateQuality(-10));   // Minimum 1
        $this->assertEquals(75, ImageUtilities::validateQuality('75')); // String conversion
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::browserSupportsWebp
     */
    public function test_browser_supports_webp_accept_header(): void
    {
        $this->assertTrue(ImageUtilities::browserSupportsWebp('', 'text/html,image/webp,*/*'));
        $this->assertFalse(ImageUtilities::browserSupportsWebp('', 'text/html,image/jpeg,*/*'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::browserSupportsWebp
     */
    public function test_browser_supports_webp_user_agents(): void
    {
        // Chrome
        $this->assertTrue(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36'));
        
        // Edge
        $this->assertTrue(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36 Edge/91.0.864.59'));
        
        // Opera
        $this->assertTrue(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36 Opera/77.0.4054.172'));
        
        // Opera with OPR
        $this->assertTrue(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36 OPR/77.0.4054.172'));
        
        // Firefox 65+
        $this->assertTrue(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:89.0) Gecko/20100101 Firefox/89.0'));
        
        // Firefox 64 (should not support)
        $this->assertFalse(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:64.0) Gecko/20100101 Firefox/64.0'));
        
        // Safari (should not support)
        $this->assertFalse(ImageUtilities::browserSupportsWebp('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1.1 Safari/605.1.15'));
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::generateMultipartBoundary
     */
    public function test_generate_multipart_boundary(): void
    {
        $boundary1 = ImageUtilities::generateMultipartBoundary();
        $boundary2 = ImageUtilities::generateMultipartBoundary();
        
        $this->assertStringStartsWith('----WebPresserBoundary', $boundary1);
        $this->assertStringStartsWith('----WebPresserBoundary', $boundary2);
        $this->assertNotEquals($boundary1, $boundary2); // Should be unique
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::buildMultipartData
     */
    public function test_build_multipart_data(): void
    {
        $fields = ['quality' => '80', 'format' => 'webp'];
        $files = [
            'image' => [
                'name' => 'test.jpg',
                'content' => 'fake-image-data',
                'type' => 'image/jpeg'
            ]
        ];
        $boundary = 'test-boundary';
        
        $result = ImageUtilities::buildMultipartData($fields, $files, $boundary);
        
        $this->assertStringContainsString('--test-boundary', $result);
        $this->assertStringContainsString('name="quality"', $result);
        $this->assertStringContainsString('80', $result);
        $this->assertStringContainsString('name="image"', $result);
        $this->assertStringContainsString('filename="test.jpg"', $result);
        $this->assertStringContainsString('Content-Type: image/jpeg', $result);
        $this->assertStringContainsString('fake-image-data', $result);
        $this->assertStringEndsWith("--test-boundary--\r\n", $result);
    }
    
    /**
     * @covers WebPresser\Utils\ImageUtilities::buildMultipartData
     */
    public function test_build_multipart_data_empty_arrays(): void
    {
        $result = ImageUtilities::buildMultipartData([], [], 'boundary');
        $this->assertEquals("--boundary--\r\n", $result);
    }
}