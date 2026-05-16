<?php

class Vizely_Admin_Test extends WP_UnitTestCase {
    
    private $admin;
    private $test_uploads_dir;
    
    public function setUp(): void {
        parent::setUp();
        $this->admin = new WebPresser_Admin();
        
        // Create test uploads directory
        $upload_dir = wp_upload_dir();
        $this->test_uploads_dir = $upload_dir['basedir'] . '/webpresser_test';
        
        if ( ! is_dir( $this->test_uploads_dir ) ) {
            wp_mkdir_p( $this->test_uploads_dir );
        }
        
        // Override wp_upload_dir for our tests
        add_filter( 'upload_dir', array( $this, 'mock_upload_dir' ) );
    }
    
    public function tearDown(): void {
        remove_filter( 'upload_dir', array( $this, 'mock_upload_dir' ) );
        $this->cleanup_test_files();
        parent::tearDown();
    }
    
    public function mock_upload_dir( $upload ) {
        $upload['basedir'] = $this->test_uploads_dir;
        $upload['baseurl'] = $upload['baseurl'] . '/webpresser_test';
        return $upload;
    }
    
    private function create_test_file( $filename, $content ) {
        $filepath = $this->test_uploads_dir . '/' . $filename;
        $dir = dirname( $filepath );
        
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        
        file_put_contents( $filepath, $content );
        return $filepath;
    }
    
    private function cleanup_test_files() {
        if ( is_dir( $this->test_uploads_dir ) ) {
            $this->delete_directory( $this->test_uploads_dir );
        }
    }
    
    private function delete_directory( $dir ) {
        if ( ! is_dir( $dir ) ) {
            return;
        }
        
        $files = array_diff( scandir( $dir ), array( '.', '..' ) );
        foreach ( $files as $file ) {
            $path = $dir . '/' . $file;
            if ( is_dir( $path ) ) {
                $this->delete_directory( $path );
            } else {
                unlink( $path );
            }
        }
        rmdir( $dir );
    }
    
    public function test_admin_class_exists() {
        $this->assertTrue( class_exists( 'WebPresser_Admin' ) );
    }
    
    public function test_calculate_file_sizes_with_matched_pairs() {
        // Create test files with known sizes
        $this->create_test_file( 'image1.jpg', str_repeat( 'A', 1000 ) );     // 1000 bytes
        $this->create_test_file( 'image1.webp', str_repeat( 'B', 700 ) );     // 700 bytes
        
        $this->create_test_file( 'image2.png', str_repeat( 'C', 2000 ) );     // 2000 bytes  
        $this->create_test_file( 'image2.webp', str_repeat( 'D', 1200 ) );    // 1200 bytes
        
        // Create orphaned files (should be ignored)
        $this->create_test_file( 'orphan.jpg', str_repeat( 'E', 500 ) );      // No webp
        $this->create_test_file( 'orphan.webp', str_repeat( 'F', 300 ) );     // No original
        
        // Test the calculation using reflection
        $reflection = new ReflectionClass( $this->admin );
        $method = $reflection->getMethod( 'calculate_file_sizes' );
        $method->setAccessible( true );
        
        $result = $method->invoke( $this->admin );
        
        // Verify results
        $this->assertEquals( 1900, $result['total_webp_size'], 'WebP total should be 700 + 1200 = 1900 bytes' );
        $this->assertEquals( 3000, $result['total_original_size'], 'Original total should be 1000 + 2000 = 3000 bytes' );
        $this->assertEquals( 2, $result['webp_count'], 'Should have 2 matched WebP files' );
        $this->assertEquals( 2, $result['original_count'], 'Should have 2 matched original files' );
        $this->assertEquals( 1100, $result['space_saved'], 'Should save 3000 - 1900 = 1100 bytes' );
    }
    
    public function test_calculate_file_sizes_webp_larger_than_original() {
        // Test case where WebP is larger (poor compression)
        $this->create_test_file( 'large_webp.jpg', str_repeat( 'X', 1000 ) );   // 1000 bytes
        $this->create_test_file( 'large_webp.webp', str_repeat( 'Y', 1500 ) );  // 1500 bytes
        
        $reflection = new ReflectionClass( $this->admin );
        $method = $reflection->getMethod( 'calculate_file_sizes' );
        $method->setAccessible( true );
        
        $result = $method->invoke( $this->admin );
        
        $this->assertEquals( 1500, $result['total_webp_size'] );
        $this->assertEquals( 1000, $result['total_original_size'] );
        $this->assertEquals( 1, $result['webp_count'] );
        $this->assertEquals( 1, $result['original_count'] );
        $this->assertEquals( -500, $result['space_saved'], 'Should show negative savings when WebP is larger' );
    }
    
    public function test_calculate_file_sizes_with_subdirectories() {
        // Test recursive directory scanning
        $this->create_test_file( '2023/01/photo1.jpg', str_repeat( 'P', 800 ) );
        $this->create_test_file( '2023/01/photo1.webp', str_repeat( 'Q', 600 ) );
        
        $this->create_test_file( '2023/02/photo2.png', str_repeat( 'R', 1200 ) );
        $this->create_test_file( '2023/02/photo2.webp', str_repeat( 'S', 900 ) );
        
        $reflection = new ReflectionClass( $this->admin );
        $method = $reflection->getMethod( 'calculate_file_sizes' );
        $method->setAccessible( true );
        
        $result = $method->invoke( $this->admin );
        
        $this->assertEquals( 1500, $result['total_webp_size'], 'WebP total should be 600 + 900 = 1500' );
        $this->assertEquals( 2000, $result['total_original_size'], 'Original total should be 800 + 1200 = 2000' );
        $this->assertEquals( 2, $result['webp_count'] );
        $this->assertEquals( 2, $result['original_count'] );
        $this->assertEquals( 500, $result['space_saved'] );
    }
    
    public function test_calculate_file_sizes_case_insensitive_extensions() {
        // Test different case variations
        $this->create_test_file( 'IMAGE1.JPG', str_repeat( 'A', 1000 ) );
        $this->create_test_file( 'IMAGE1.webp', str_repeat( 'B', 700 ) );
        
        $this->create_test_file( 'image2.PNG', str_repeat( 'C', 800 ) );
        $this->create_test_file( 'image2.webp', str_repeat( 'D', 600 ) );
        
        $this->create_test_file( 'image3.jpeg', str_repeat( 'E', 1200 ) );
        $this->create_test_file( 'image3.webp', str_repeat( 'F', 900 ) );
        
        $reflection = new ReflectionClass( $this->admin );
        $method = $reflection->getMethod( 'calculate_file_sizes' );
        $method->setAccessible( true );
        
        $result = $method->invoke( $this->admin );
        
        $this->assertEquals( 2200, $result['total_webp_size'], 'WebP total should be 700 + 600 + 900 = 2200' );
        $this->assertEquals( 3000, $result['total_original_size'], 'Original total should be 1000 + 800 + 1200 = 3000' );
        $this->assertEquals( 3, $result['webp_count'] );
        $this->assertEquals( 3, $result['original_count'] );
        $this->assertEquals( 800, $result['space_saved'] );
    }
    
    public function test_calculate_file_sizes_empty_directory() {
        // Test with no files (clean directory)
        $reflection = new ReflectionClass( $this->admin );
        $method = $reflection->getMethod( 'calculate_file_sizes' );
        $method->setAccessible( true );
        
        $result = $method->invoke( $this->admin );
        
        $this->assertEquals( 0, $result['total_webp_size'] );
        $this->assertEquals( 0, $result['total_original_size'] );
        $this->assertEquals( 0, $result['webp_count'] );
        $this->assertEquals( 0, $result['original_count'] );
        $this->assertEquals( 0, $result['space_saved'] );
    }
}