<?php

namespace Vizely\Tests\Helpers;

use WP_UnitTestCase;

/**
 * Base test case class for WebPresser Plugin tests.
 * 
 * This class extends WP_UnitTestCase to provide WordPress-specific testing functionality.
 * All integration tests should extend this class.
 */
class TestCase extends WP_UnitTestCase
{
    /**
     * Set up before each test method.
     */
    public function setUp(): void
    {
        parent::setUp();
        
        // Common setup for all tests
        $this->clearTemporaryFiles();
    }
    
    /**
     * Tear down after each test method.
     */
    public function tearDown(): void
    {
        $this->clearTemporaryFiles();
        
        parent::tearDown();
    }
    
    /**
     * Clear any temporary files created during testing.
     */
    protected function clearTemporaryFiles(): void
    {
        $upload_dir = wp_upload_dir();
        $temp_files = glob($upload_dir['path'] . '/webpresser-test-*');
        
        foreach ($temp_files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    
    /**
     * Create a test image file for testing.
     *
     * @param string $filename The filename to create.
     * @param int    $width    The image width.
     * @param int    $height   The image height.
     * @return string The path to the created file.
     */
    protected function createTestImage(string $filename = 'test.jpg', int $width = 100, int $height = 100): string
    {
        $upload_dir = wp_upload_dir();
        $filepath = $upload_dir['path'] . '/' . $filename;
        
        // Create a simple test image
        $image = imagecreate($width, $height);
        $background = imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);
        
        imagestring($image, 5, 10, 10, 'TEST', $text_color);
        
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        switch (strtolower($extension)) {
            case 'png':
                imagepng($image, $filepath);
                break;
            case 'gif':
                imagegif($image, $filepath);
                break;
            default:
                imagejpeg($image, $filepath, 90);
                break;
        }
        
        imagedestroy($image);
        
        return $filepath;
    }
    
    /**
     * Assert that a file exists and is readable.
     *
     * @param string $filepath The file path to check.
     * @param string $message  Optional failure message.
     */
    protected function assertFileExistsAndReadable(string $filepath, string $message = ''): void
    {
        $this->assertFileExists($filepath, $message);
        $this->assertTrue(is_readable($filepath), $message ?: "File $filepath is not readable");
    }
}