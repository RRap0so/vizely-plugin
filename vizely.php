<?php
/**
 * Plugin Name: Vizely
 * Description: Automatic WebP image conversion and optimization plugin
 * Version: 1.0.0
 * Author: Vizely
 * Text Domain: vizely
 */

if (!defined('ABSPATH')) {
    exit;
}

define('VIZELY_VERSION', '1.0.0');
define('VIZELY_PLUGIN_URL', plugin_dir_url(__FILE__));
define('VIZELY_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('VIZELY_API_URL', defined('VIZELY_BACKEND_URL') ? VIZELY_BACKEND_URL : get_option('vizely_api_url', 'https://vizely.net'));

// Check if Action Scheduler is already available from another plugin (like WooCommerce)
$action_scheduler_available = class_exists('ActionScheduler') || function_exists('as_enqueue_async_action');

// Only load our Action Scheduler if it's not already available
if (!$action_scheduler_available) {
    require_once VIZELY_PLUGIN_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
}

require_once VIZELY_PLUGIN_PATH . 'admin.php';
require_once VIZELY_PLUGIN_PATH . 'src/Job/JobManager.php';

class Vizely {
    
    public function __construct() {
        $this->load_action_scheduler();
        
        add_action('plugins_loaded', array($this, 'init'), 20);
        
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    private function load_action_scheduler() {
        // Check if Action Scheduler is already available from another plugin
        $action_scheduler_available = class_exists('ActionScheduler') || function_exists('as_enqueue_async_action');
        
        // Only load our Action Scheduler if it's not already available
        if (!$action_scheduler_available) {
            require_once VIZELY_PLUGIN_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
        }
    }
    
    public function init() {
        if (!class_exists('ActionScheduler')) {
            add_action('admin_notices', array($this, 'action_scheduler_missing_notice'));
            return;
        }
        
        // Only initialize Action Scheduler if it hasn't been initialized yet
        if (!did_action('action_scheduler_init')) {
            // If we're using our own Action Scheduler, initialize it
            if (file_exists(VIZELY_PLUGIN_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php')) {
                ActionScheduler::init(VIZELY_PLUGIN_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php');
            }
        }
        
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_filter('wp_handle_upload', array($this, 'handle_upload'));
        add_filter('wp_generate_attachment_metadata', array($this, 'convert_thumbnails'), 10, 2);
        add_filter('wp_get_attachment_image_src', array($this, 'serve_webp'), 10, 4);
        add_filter('wp_get_attachment_url', array($this, 'serve_webp_url'), 10, 2);
        add_filter('wp_calculate_image_srcset', array($this, 'serve_webp_srcset'), 10, 5);
        add_action('admin_notices', array($this, 'quota_exceeded_notice'));
        add_action('admin_notices', array($this, 'account_deleted_notice'));
        add_filter('site_status_tests', array($this, 'add_site_health_tests'));


        add_action('wp_ajax_webpresser_mass_convert', array($this, 'ajax_mass_convert'));
        add_action('wp_ajax_webpresser_mass_delete', array($this, 'ajax_mass_delete'));
        add_action('wp_ajax_webpresser_get_bulk_progress', array($this, 'ajax_get_bulk_progress'));
        add_action('vizely_bulk_convert_batch', array($this, 'run_bulk_convert_batch'), 10, 2);
        add_action('vizely_bulk_delete_batch', array($this, 'run_bulk_delete_batch'), 10, 1);



        add_action('wp_ajax_webpresser_convert_single', array($this, 'ajax_convert_single'));
        add_action('wp_ajax_webpresser_delete_single', array($this, 'ajax_delete_single'));
        add_action('wp_ajax_webpresser_convert_multiple', array($this, 'ajax_convert_multiple'));
        add_action('wp_ajax_webpresser_connect_existing', array($this, 'ajax_connect_existing'));


        add_action('admin_init', array($this, 'ensure_token_valid'));
        add_action('template_redirect', array($this, 'serve_webp_direct'));
        add_action('init', array($this, 'start_output_buffer'));
        add_action('delete_attachment', array($this, 'delete_attachment'));
        add_action('admin_init', array($this, 'welcome_screen_redirect'));
        add_action('wp_ajax_webpresser_scan_library', array($this, 'ajax_scan_library'));
        add_action('wp_ajax_webpresser_auto_setup', array($this, 'ajax_auto_setup'));
        add_action('action_scheduler_loaded', array($this, 'schedule_actions'));
    }

    public function schedule_actions() {
        if (!as_next_scheduled_action('vizely_cleanup_old_jobs')) {
            as_schedule_recurring_action(
                time(),
                DAY_IN_SECONDS,
                'vizely_cleanup_old_jobs',
                array(),
                'vizely-maintenance'
            );
        }
        
        if (!as_has_scheduled_action('action_scheduler_run_recurring_actions_schedule_hook')) {
            as_schedule_recurring_action(
                time(),
                DAY_IN_SECONDS,
                'action_scheduler_run_recurring_actions_schedule_hook',
                array(),
                'ActionScheduler',
                true,
                20
            );
        }
    }
    
    public function action_scheduler_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><strong>WebPresser Error:</strong> <?php _e('Action Scheduler library is required but not available. This usually happens when there are conflicts with other plugins. Please try deactivating other plugins temporarily to identify the conflict, or contact support.', 'webpresser'); ?></p>
        </div>
        <?php
    }
    

    
    public function activate() {
        if (class_exists('ActionScheduler')) {
            // Only initialize if not already initialized and we have our own Action Scheduler
            if (!did_action('action_scheduler_init') && file_exists(VIZELY_PLUGIN_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php')) {
                ActionScheduler::init(VIZELY_PLUGIN_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php');
            }
            
            if (class_exists('ActionScheduler_DataController')) {
                ActionScheduler_DataController::init();
            }
        }
        
        add_option('vizely_do_activation_redirect', true);
    }
    
    public function deactivate() {
        as_unschedule_all_actions('', array(), 'vizely-conversions');
        as_unschedule_all_actions('', array(), 'vizely-deletions');
        as_unschedule_all_actions('', array(), 'vizely-maintenance');
        
        delete_option('vizely_backend_credentials');
        delete_option('vizely_jwt_token');
        delete_option('vizely_jwt_expires');
    }
    
    private function auto_setup() {
        $admin_email = get_option('admin_email');
        $site_name = get_option('blogname');
        $site_url = get_site_url();
        

        
        $password = wp_generate_password(32, false);
        
        $registration_data = array(
            'email' => $admin_email,
            'password' => $password,
            'name' => $site_name . ' Admin',
            'domain' => $site_url
        );
        
        $backend_user = $this->register_admin($registration_data);
        
        if ($backend_user === 'account_exists') {
            return 'account_exists';
        }
        
        if ($backend_user && isset($backend_user['id'])) {
            update_option('vizely_backend_credentials', array(
                'email' => $admin_email,
                'password' => $this->encrypt_password($password),
                'password_plain' => $password,
                'user_id' => $backend_user['id']
            ));
            
            $this->refresh_jwt_token();
            $this->send_account_creation_notification($admin_email, $site_name);
            return true;
        }
        
        // If we get here, registration failed for some other reason
        return false;
    }
    
    private function register_admin($data) {
        
        $response = wp_remote_post(VIZELY_API_URL . '/api/auth/register', array(
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($data),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);
        
        if ($response_code === 200 || $response_code === 201) {
            // Validate that we have a proper user object with an ID
            if ($response_data && isset($response_data['id'])) {
                return $response_data;
            }
            return false;
        }
        
        // Check if account already exists (400 error)
        if ($response_code === 400 && isset($response_data['error']) && strpos($response_data['error'], 'email') !== false) {
            return 'account_exists';
        }
        
        // Check if account already exists (500 error with duplicate entry)
        if ($response_code === 500 && isset($response_data['debug']) && strpos($response_data['debug'], 'Duplicate entry') !== false) {
            return 'account_exists';
        }
        
        return false;
    }
    
    private function send_account_creation_notification($admin_email, $site_name) {
        $subject = 'WebPresser Account Created for ' . $site_name;
        $message = "Hello!\n\n";
        $message .= "WebPresser has automatically created an account for your WordPress site: {$site_name}\n\n";
        $message .= "Account Details:\n";
        $message .= "- Email: {$admin_email}\n";
        $message .= "- Site: " . get_site_url() . "\n\n";
        $message .= "Your account is ready and WebPresser will automatically start converting your images to WebP format for better performance.\n\n";
        $message .= "You can manage your account and view usage statistics in your WordPress admin under WebPresser settings.\n\n";
        $message .= "If you have any questions, please contact our support team.\n\n";
        $message .= "Best regards,\n";
        $message .= "The WebPresser Team";
        
        wp_mail($admin_email, $subject, $message);

    }
    
    private function encrypt_password($password) {
        if (defined('AUTH_KEY')) {
            return hash_hmac('sha256', $password, AUTH_KEY);
        }
        return base64_encode($password);
    }
    

    
    public function refresh_jwt_token() {
        $credentials = get_option('vizely_backend_credentials');
        
        if (!$credentials) {
    
            return false;
        }
        

        
        // Use plain password for API calls, encrypted for storage
        $password = isset($credentials['password_plain']) ? $credentials['password_plain'] : $credentials['password'];
        
        $response = wp_remote_post(VIZELY_API_URL . '/api/auth/login', array(
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode(array(
                'email' => $credentials['email'],
                'password' => $password
            )),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {

            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        

        
        if ($response_code === 200) {
            $data = json_decode($response_body, true);
            if (isset($data['token'])) {
                update_option('vizely_jwt_token', $data['token']);
                update_option('vizely_jwt_expires', time() + (24 * 60 * 60)); // 24 hours
                return $data['token'];
            } else {
                // No token in response
            }
        } elseif ($response_code === 401) {
            // Credentials are invalid - clear them to force re-setup
            delete_option('vizely_backend_credentials');
            delete_option('vizely_jwt_token');
            delete_option('vizely_jwt_expires');
            return false;
        } else {
            // Other error - don't clear credentials, just return false
            return false;
        }
        
        return false;
    }
    
    public function get_current_token() {
        $token = get_option('vizely_jwt_token');
        $expires = get_option('vizely_jwt_expires', 0);
        
        if (!$token || time() > ($expires - 300)) {
            $token = $this->refresh_jwt_token();
        }
        
        return $token;
    }
    
    public function ensure_token_valid() {
        if (is_admin() && isset($_GET['page']) && $_GET['page'] === 'webpresser') {
            $this->get_current_token();
        }
    }
    
    public function handle_upload($upload) {
        if (!$this->is_convertible_image($upload['file'])) {
            return $upload;
        }
        
        $jwt_token = $this->get_current_token();
        
        if (!$jwt_token) {
            return $upload;
        }
        
        $conversion_result = $this->api_convert($upload['file'], $jwt_token);
        
        // Store the quality being used for this conversion
        if ($conversion_result['success']) {
            $quality_used = $this->determine_optimal_quality($upload['file'], filesize($upload['file']));
            update_option('vizely_last_quality', $quality_used);
        }
        
        if ($conversion_result['success']) {
            $webp_file = $this->save_webp_locally($upload, $conversion_result['data'], $quality_used);
            if ($webp_file) {
                $upload['webp_file'] = $webp_file;
                $upload['webp_url'] = $webp_file['url'];
                
                // Metadata tracking is handled in save_webp_locally
            }
        }
        
        return $upload;
    }
    
    private function is_convertible_image($file_path) {
        $mime_type = mime_content_type($file_path);
        return in_array($mime_type, array('image/jpeg', 'image/jpg', 'image/png'));
    }
    
    private function determine_optimal_quality($image_file, $file_size) {
        // Get global quality setting as baseline
        $base_quality = intval(get_option('vizely_quality', '80'));
        
        // Get file extension
        $extension = strtolower(pathinfo($image_file, PATHINFO_EXTENSION));
        
        // Use the user's configured quality setting for all file types
        $quality = $base_quality;
        
        // Ensure quality is within valid range
        return max(1, min(100, $quality));
    }
    
    private function api_convert($image_file, $jwt_token, $custom_quality = null) {
        if (!file_exists($image_file)) {
            return array('success' => false, 'error' => 'file_not_found');
        }
        
        $file_content = file_get_contents($image_file);
        $filename = basename($image_file);
        $file_size = strlen($file_content);
        
        // Get quality setting - use custom quality if provided, otherwise determine optimal
        if ($custom_quality !== null) {
            $quality = $custom_quality;
        } else {
            $quality = $this->determine_optimal_quality($image_file, $file_size);
        }
        
        // Use WordPress native wp_remote_post with base64-encoded image data
        $base64_image = base64_encode($file_content);
        
        $response = wp_remote_post(VIZELY_API_URL . '/api/convert/', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $jwt_token,
                'Content-Type' => 'application/x-www-form-urlencoded'
            ),
            'body' => array(
                'image' => $base64_image,
                'filename' => $filename,
                'quality' => $quality
            ),
            'timeout' => 60
        ));
        
        if (is_wp_error($response)) {
            return array('success' => false, 'error' => 'network_error');
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code === 200) {
            $webp_size = strlen($response_body);
            return array('success' => true, 'data' => $response_body, 'quality' => $quality);
        } else {
            // Check if account is invalid (401/403/404) - account might be deleted
            if ($response_code === 401 || $response_code === 403 || $response_code === 404) {
                $this->handle_account_deletion();
                return array('success' => false, 'error' => 'account_invalid');
            }
            
            // Check if quota exceeded
            if ($response_code === 402) {
                // Set transient for admin notice
                set_transient('vizely_quota_exceeded', true, 300); // 5 minutes
                
                // Parse the error message
                $error_data = json_decode($response_body, true);
                return array('success' => false, 'error' => 'quota_exceeded');
            }
        }
        
        return array('success' => false, 'error' => 'conversion_failed');
    }
    

    

    
    private function save_webp_locally($original_upload, $webp_data, $quality = null) {
        $original_path = $original_upload['file'];
        $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $original_path);
        
        $upload_dir = dirname($webp_path);
        if (!is_writable($upload_dir)) {
            return false;
        }
        
        $bytes_written = file_put_contents($webp_path, $webp_data);
        if ($bytes_written === false) {
            return false;
        }
        
        if (!file_exists($webp_path)) {
            return false;
        }
        
        // Add metadata to track this as a WebPresser-generated file
        $metadata = array(
            'is_webpresser' => 'yes',
            'generated_at' => current_time('mysql'),
            'version' => VIZELY_VERSION,
            'original_file' => $original_path,
            'file_size' => $bytes_written
        );
        
        // Add quality if provided
        if ($quality !== null) {
            $metadata['quality'] = $quality;
        }
        
        $this->add_webp_metadata($webp_path, $metadata);
        
        return array(
            'file' => $webp_path,
            'url' => str_replace(basename($original_upload['file']), basename($webp_path), $original_upload['url']),
            'type' => 'image/webp'
        );
    }
    
    public function serve_webp($image, $attachment_id, $size, $icon) {
        if (!get_option('vizely_serve_webp', '1') || !$this->browser_supports_webp()) {
            return $image;
        }
        
        if (!$image || empty($image[0])) {
            return $image;
        }
        
        $original_url = $image[0];
        
        // Find WebP that matches current quality setting
        $quality_webp_url = $this->find_quality_webp_url($original_url);
        if ($quality_webp_url) {
            $image[0] = $quality_webp_url;
        }
        
        return $image;
    }
    
    public function serve_webp_url($url, $attachment_id) {
        if (!get_option('vizely_serve_webp', '1') || !$this->browser_supports_webp()) {
            return $url;
        }
        
        if (!preg_match('/\.(jpg|jpeg|png)$/i', $url)) {
            return $url;
        }
        
        // Find WebP that matches current quality setting
        $quality_webp_url = $this->find_quality_webp_url($url);
        if ($quality_webp_url) {
            return $quality_webp_url;
        }
        
        return $url;
    }
    
    public function serve_webp_srcset($sources, $size_array, $image_src, $image_meta, $attachment_id) {
        if (!get_option('vizely_serve_webp', '1') || !$this->browser_supports_webp()) {
            return $sources;
        }
        
        foreach ($sources as $width => $source) {
            // Find WebP that matches current quality setting
            $quality_webp_url = $this->find_quality_webp_url($source['url']);
            if ($quality_webp_url) {
                $sources[$width]['url'] = $quality_webp_url;
            }
        }
        
        return $sources;
    }
    
    public function serve_webp_direct() {
        if (!get_option('vizely_serve_webp', '1') || !$this->browser_supports_webp()) {
            return;
        }
        
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        
        if (preg_match('/\.(?:jpe?g|png)$/i', $request_uri)) {
            $webp_request = preg_replace('/\.(jpe?g|png)$/i', '.webp', $request_uri);
            $webp_path = $_SERVER['DOCUMENT_ROOT'] . $webp_request;
            
            // Only serve WebP if it exists AND was generated by our plugin
            if (file_exists($webp_path) && $this->is_webp_generated_by_plugin($webp_path)) {
                header('Content-Type: image/webp');
                header('Content-Length: ' . filesize($webp_path));
                readfile($webp_path);
                exit;
            }
        }
    }
    
    public function start_output_buffer() {
        if (!is_admin() && get_option('vizely_serve_webp', '1') && $this->browser_supports_webp()) {
            ob_start(array($this, 'replace_images_in_html'));
        }
    }
    
    public function replace_images_in_html($html) {
        if (!$this->browser_supports_webp()) {
            return $html;
        }
        
        $upload_dir = wp_upload_dir();
        $upload_url = $upload_dir['baseurl'];
        
        $pattern = '/(' . preg_quote($upload_url, '/') . '\/[^\s"\'>]+\.(jpe?g|png))/i';
        
        return preg_replace_callback($pattern, function($matches) {
            $original_url = $matches[1];
            $webp_url = preg_replace('/\.(jpe?g|png)$/i', '.webp', $original_url);
            
            // Only serve WebP if it exists AND was generated by our plugin
            if ($this->webp_file_exists($webp_url) && $this->is_webp_generated_by_plugin_url($webp_url)) {
                return $webp_url;
            }
            
            return $original_url;
        }, $html);
    }
    
    private function browser_supports_webp() {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (strpos($accept, 'image/webp') !== false) {
            return true;
        }
        
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        if (strpos($user_agent, 'Chrome') !== false && strpos($user_agent, 'Version') === false) {
            return true;
        }
        if (strpos($user_agent, 'Edge') !== false) {
            return true;
        }
        if (strpos($user_agent, 'Opera') !== false || strpos($user_agent, 'OPR') !== false) {
            return true;
        }
        if (strpos($user_agent, 'Firefox') !== false) {
            preg_match('/Firefox\/(\d+)/', $user_agent, $matches);
            if (isset($matches[1]) && intval($matches[1]) >= 65) {
                return true;
            }
        }
        
        return false;
    }
    
    private function webp_file_exists($webp_url) {
        $upload_dir = wp_upload_dir();
        $webp_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $webp_url);
        
        return file_exists($webp_path);
    }
    

    

    
    private function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
    


    public function ajax_mass_convert() {
        if (!current_user_can('manage_options')) wp_send_json_error('Insufficient permissions.');
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) wp_send_json_error('Invalid nonce.');

        $overwrite = isset($_POST['overwrite']) && $_POST['overwrite'] === '1';
        $attachments = get_posts(array(
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'numberposts' => -1,
            'post_status' => 'inherit',
            'fields' => 'ids'
        ));

        $queue = [];
        foreach ($attachments as $id) {
            $file_path = get_attached_file($id);
            if ($file_path && file_exists($file_path)) {
                $webp = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $file_path);
                if (!file_exists($webp) || $overwrite) {
                    $queue[] = $id;
                }
            }
        }

        if (empty($queue)) {
            wp_send_json_error('No images need conversion.');
            return;
        }

        $token = 'convert_' . wp_generate_uuid4();
        $progress = ['total' => count($queue), 'processed' => 0, 'success' => 0, 'failed' => 0];
        set_transient('vizely_progress_' . $token, $progress, HOUR_IN_SECONDS);
        set_transient('vizely_queue_' . $token, $queue, HOUR_IN_SECONDS);

        as_enqueue_async_action('vizely_bulk_convert_batch', ['token' => $token, 'overwrite' => $overwrite], 'vizely-conversions');
        
        // Also set an option to indicate a job is running
        update_option('vizely_active_bulk_job', $token);

        wp_send_json_success(['token' => $token, 'total' => $progress['total']]);
    }

    public function ajax_mass_delete() {
        if (!current_user_can('manage_options')) wp_send_json_error('Insufficient permissions.');
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) wp_send_json_error('Invalid nonce.');

        $tracked_webps = $this->get_all_tracked_webp_images();
        $queue = array_keys($tracked_webps);

        if (empty($queue)) {
            wp_send_json_error('No WebP files found to delete.');
            return;
        }

        $token = 'delete_' . wp_generate_uuid4();
        $progress = ['total' => count($queue), 'processed' => 0, 'success' => 0, 'failed' => 0];
        set_transient('vizely_progress_' . $token, $progress, HOUR_IN_SECONDS);
        set_transient('vizely_queue_' . $token, $queue, HOUR_IN_SECONDS);

        as_enqueue_async_action('vizely_bulk_delete_batch', ['token' => $token], 'vizely-deletions');

        // Use a different option for the active deletion job
        update_option('vizely_active_bulk_job', $token);

        wp_send_json_success(['token' => $token, 'total' => $progress['total']]);
    }


    public function run_bulk_convert_batch($token, $overwrite) {
        $progress_key = 'vizely_progress_' . $token;
        $queue_key = 'vizely_queue_' . $token;

        $progress = get_transient($progress_key);
        $queue = get_transient($queue_key);

        if ($progress === false || $queue === false) {
            // Job has expired or been completed
            delete_option('vizely_active_bulk_job');
            return;
        }

        $batch_size = 10;
        $processed_in_this_batch = 0;

        while ($processed_in_this_batch < $batch_size && !empty($queue)) {
            $attachment_id = array_shift($queue);
            $result = $this->convert_single_image($attachment_id, $overwrite);
            
            $progress['processed']++;
            if ($result['success']) {
                $progress['success']++;
            } else {
                $progress['failed']++;
                // Check if this is a quota exceeded error
                if (isset($result['error']) && $result['error'] === 'quota_exceeded') {
                    // Stop the entire job when quota is exceeded
                    $progress['error'] = 'quota_exceeded';
                    $progress['error_message'] = 'Quota exceeded. Please upgrade your plan to continue converting images.';
                    set_transient($progress_key, $progress, HOUR_IN_SECONDS);
                    delete_transient($queue_key);
                    delete_option('vizely_active_bulk_job');
                    return;
                }
            }
            $processed_in_this_batch++;
        }

        set_transient($progress_key, $progress, HOUR_IN_SECONDS);
        set_transient($queue_key, $queue, HOUR_IN_SECONDS);

        if (!empty($queue)) {
            as_enqueue_async_action('vizely_bulk_convert_batch', ['token' => $token, 'overwrite' => $overwrite], 'vizely-conversions');
        } else {
            // Last batch is done
            delete_transient($queue_key);
            // Keep progress for a while for final status check
            set_transient($progress_key, $progress, 5 * MINUTE_IN_SECONDS);
            delete_option('vizely_active_bulk_job');
        }
    }

    public function run_bulk_delete_batch($token) {
        $progress_key = 'vizely_progress_' . $token;
        $queue_key = 'vizely_queue_' . $token;

        $progress = get_transient($progress_key);
        $queue = get_transient($queue_key);

        if ($progress === false || $queue === false) {
            delete_option('vizely_active_bulk_job');
            return;
        }

        $batch_size = 20; // Deleting is faster, can use a larger batch
        $processed_in_this_batch = 0;

        while ($processed_in_this_batch < $batch_size && !empty($queue)) {
            $webp_path = array_shift($queue);
            
            // Re-using the existing single file deletion logic
            $this->delete_single_webp_file($webp_path);

            // We assume success unless the file still exists.
            if (!file_exists($webp_path)) {
                $progress['success']++;
            } else {
                $progress['failed']++;
            }
            $progress['processed']++;
            $processed_in_this_batch++;
        }

        set_transient($progress_key, $progress, HOUR_IN_SECONDS);
        set_transient($queue_key, $queue, HOUR_IN_SECONDS);

        if (!empty($queue)) {
            as_enqueue_async_action('vizely_bulk_delete_batch', ['token' => $token], 'vizely-deletions');
        } else {
            delete_transient($queue_key);
            set_transient($progress_key, $progress, 5 * MINUTE_IN_SECONDS);
            delete_option('vizely_active_bulk_job');
        }
    }


    public function ajax_get_bulk_progress() {
        if (!current_user_can('manage_options')) wp_send_json_error('Insufficient permissions.');
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) wp_send_json_error('Invalid nonce.');
        
        $token = sanitize_text_field($_POST['token']);
        
        // Run a few actions from the queue to drive progress
        if (class_exists('ActionScheduler_QueueRunner')) {
            $runner = ActionScheduler_QueueRunner::instance();
            $runner->run('default', 5); // Run up to 5 actions
        }
        
        $progress = get_transient('vizely_progress_' . $token);
        
        if ($progress === false) {
            wp_send_json_error('Could not retrieve job progress. It may have expired.');
            return;
        }

        // Check if there's an error in the progress (like quota exceeded)
        if (isset($progress['error'])) {
            wp_send_json_success(['progress' => $progress, 'finished' => true]);
            return;
        }

        $is_finished = ($progress['processed'] >= $progress['total']);

        wp_send_json_success(['progress' => $progress, 'finished' => $is_finished]);
    }

    private function get_user_info($jwt_token) {
        // Get user info with plan from /api/user/me 
        $user_response = wp_remote_get(VIZELY_API_URL . '/api/user/me', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $jwt_token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 15
        ));
        
        if (is_wp_error($user_response) || wp_remote_retrieve_response_code($user_response) !== 200) {
            return false;
        }
        
        $user_data = json_decode(wp_remote_retrieve_body($user_response), true);
        
        if (!$user_data || !isset($user_data['plan'])) {
            return false;
        }
        
        // Return the data in expected format
        $result = array(
            'plan' => $user_data['plan'],
            'usage' => array('current' => $user_data['current_usage'] ?? 0)
        );
        
        return $result;
    }
    

    

    

    

    

    

    
    public function convert_single_image($attachment_id, $overwrite = false) {
        $jwt_token = $this->get_current_token();
        if (!$jwt_token) {
            return array('success' => false, 'error' => 'No valid JWT token');
        }

        $file_path = get_attached_file($attachment_id);
        if (!$file_path || !file_exists($file_path)) {
            return array('success' => false, 'error' => 'File not found');
        }

        if (!$this->is_convertible_image($file_path)) {
            return array('success' => false, 'error' => 'File is not a convertible image');
        }

        $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $file_path);
        if (file_exists($webp_path) && !$overwrite) {
            return array('success' => true, 'message' => 'WebP already exists');
        }

        try {
            $webp_data = $this->api_convert($file_path, $jwt_token);
            if ($webp_data['success'] && isset($webp_data['data'])) {
                $quality = isset($webp_data['quality']) ? $webp_data['quality'] : null;

                $original_upload = array(
                    'file' => $file_path,
                    'url'  => wp_get_attachment_url($attachment_id)
                );

                $result = $this->save_webp_locally($original_upload, $webp_data['data'], $quality);

                return array('success' => true, 'message' => 'Image converted successfully');
            } else {
                // Check if this is a quota exceeded error
                if (isset($webp_data['error']) && $webp_data['error'] === 'quota_exceeded') {
                    return array('success' => false, 'error' => 'quota_exceeded');
                }
                return array('success' => false, 'error' => 'API conversion failed');
            }
        } catch (Exception $e) {
            return array('success' => false, 'error' => 'Conversion failed: ' . $e->getMessage());
        }
    }

    public function ajax_convert_single() {
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        $attachment_id = isset($_POST['attachment_id']) ? intval($_POST['attachment_id']) : 0;
        if (!$attachment_id) {
            wp_send_json_error('Missing attachment ID');
            return;
        }

        $result = $this->convert_single_image($attachment_id);

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result['error']);
        }
    }

    public function ajax_delete_single() {
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        $attachment_id = isset($_POST['attachment_id']) ? intval($_POST['attachment_id']) : 0;
        if (!$attachment_id) {
            wp_send_json_error('Missing attachment ID');
            return;
        }

        $file_path = get_attached_file($attachment_id);
        if (!$file_path || !file_exists($file_path)) {
            wp_send_json_error('Original file not found');
            return;
        }

        $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $file_path);
        
        if (file_exists($webp_path) && $this->is_webp_generated_by_plugin($webp_path)) {
            $this->delete_single_webp_file($webp_path);
            wp_send_json_success(array('message' => 'WebP file deleted successfully'));
        } else {
            wp_send_json_error('WebP file not found or not generated by WebPresser');
        }
    }

    public function ajax_convert_multiple() {
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        $attachment_ids = isset($_POST['attachment_ids']) ? $_POST['attachment_ids'] : array();
        if (empty($attachment_ids) || !is_array($attachment_ids)) {
            wp_send_json_error('No attachment IDs provided');
            return;
        }

        // Limit to prevent abuse
        if (count($attachment_ids) > 100) {
            wp_send_json_error('Too many images selected. Please select 100 or fewer images.');
            return;
        }

        $converted_count = 0;
        $failed_count = 0;
        $errors = array();

        foreach ($attachment_ids as $attachment_id) {
            $attachment_id = intval($attachment_id);
            if ($attachment_id <= 0) {
                continue;
            }

            try {
                $result = $this->convert_single_image($attachment_id, false);
                if ($result) {
                    $converted_count++;
                } else {
                    $failed_count++;
                    $errors[] = "Failed to convert attachment ID: $attachment_id";
                }
            } catch (Exception $e) {
                $failed_count++;
                $errors[] = "Error converting attachment ID $attachment_id: " . $e->getMessage();
            }
        }

        if ($converted_count > 0) {
            wp_send_json_success(array(
                'converted' => $converted_count,
                'failed' => $failed_count,
                'errors' => $errors
            ));
        } else {
            wp_send_json_error('No images were converted successfully. ' . implode('; ', $errors));
        }
    }

    public function ajax_connect_existing() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'vizely_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }
        
        $email = sanitize_email($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($email) || empty($password)) {
            wp_send_json_error('Email and password are required');
            return;
        }
        
        // Test login with provided credentials
        $response = wp_remote_post(VIZELY_API_URL . '/api/auth/login', array(
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode(array(
                'email' => $email,
                'password' => $password
            )),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error('Connection error: ' . $response->get_error_message());
            return;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code === 200) {
            $data = json_decode($response_body, true);
            if (isset($data['token'])) {
                // Store the existing account credentials with encryption
                update_option('vizely_backend_credentials', array(
                    'email' => $email,
                    'password' => $this->encrypt_password($password),
                    'password_plain' => $password, // Keep plain for API calls
                    'user_id' => $data['user_id'] ?? null
                ));
                
                // Store the JWT token
                update_option('vizely_jwt_token', $data['token']);
                update_option('vizely_jwt_expires', time() + (24 * 60 * 60)); // 24 hours
                
                // Clear the temporary form fields
                delete_option('vizely_existing_email');
                delete_option('vizely_existing_password');
                
                wp_send_json_success('Account connected successfully');
            } else {
                wp_send_json_error('Invalid response from server');
            }
        } elseif ($response_code === 401) {
            wp_send_json_error('Invalid email or password');
        } else {
            $error_data = json_decode($response_body, true);
            $error_message = isset($error_data['error']) ? $error_data['error'] : 'Login failed';
            wp_send_json_error($error_message);
        }
    }
    


    public function delete_attachment($attachment_id) {
        // This function is now handled by the asynchronous job system
        // and the direct cleanup_attachment_webps function is no longer needed.
        // We can add a new job to the queue here if we want to delete
        // associated WebP files when an attachment is deleted from the media library.
        $this->cleanup_attachment_webps($attachment_id);
    }

    public function delete_single_webp_file($webp_path) {
        if (empty($webp_path)) {
            return;
        }

        // Security check: ensure the path is within the uploads directory
        $uploads_dir = wp_upload_dir()['basedir'];
        if (strpos(realpath($webp_path), realpath($uploads_dir)) !== 0) {
            return;
        }
        
        if (file_exists($webp_path)) {
            if ($this->is_webp_generated_by_plugin($webp_path)) {
                if (unlink($webp_path)) {
                    $this->remove_webp_metadata($webp_path);
                }
            }
        } else {
            $this->remove_webp_metadata($webp_path);
        }

    }
    
    // Convert thumbnails after WordPress generates them
    public function convert_thumbnails($metadata, $attachment_id) {
        if (!isset($metadata['sizes'])) {
            return $metadata;
        }
        
        $jwt_token = $this->get_current_token();
        if (!$jwt_token) {
            return $metadata;
        }
        
        $upload_dir = wp_upload_dir();
        $base_path = dirname(get_attached_file($attachment_id));
        
        foreach ($metadata['sizes'] as $size_name => $size_data) {
            $thumb_path = $base_path . '/' . $size_data['file'];
            
            if ($this->is_convertible_image($thumb_path)) {
                $conversion_result = $this->api_convert($thumb_path, $jwt_token);
                if ($conversion_result['success']) {
                    // Store the quality being used for this conversion
                    $quality_used = $this->determine_optimal_quality($thumb_path, filesize($thumb_path));
                    update_option('vizely_last_quality', $quality_used);
                    
                    $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $thumb_path);
                    if (file_put_contents($webp_path, $conversion_result['data']) !== false) {
                        // Track the thumbnail WebP file with metadata
                        $this->add_webp_metadata($webp_path, array(
                            'is_webpresser' => 'yes',
                            'quality' => $quality_used,
                            'original_file' => $thumb_path,
                            'original_size' => filesize($thumb_path),
                            'webp_size' => filesize($webp_path),
                            'generated_at' => current_time('mysql'),
                            'version' => '1.0.0',
                            'type' => 'thumbnail',
                            'size_name' => $size_name
                        ));
                    }
                }
            }
        }
        
        return $metadata;
    }
    
    // Show admin notice when quota is exceeded
    public function quota_exceeded_notice() {
        // Test trigger - if test_quota parameter is set, show notice
        if (isset($_GET['test_quota']) && $_GET['test_quota'] == '1') {
            set_transient('vizely_quota_exceeded', true, 300);
        }
        
        if (get_transient('vizely_quota_exceeded')) {
            // Get current usage info
            $jwt_token = $this->get_current_token();
            if ($jwt_token) {
                $user_info = $this->get_user_info_for_notice($jwt_token);
                $plan_name = isset($user_info['plan']['name']) ? $user_info['plan']['name'] : 'Unknown';
                $quota = isset($user_info['plan']['quota']) ? $user_info['plan']['quota'] : 0;
                $usage = isset($user_info['usage']['current']) ? $user_info['usage']['current'] : 0;
                
                echo '<div class="notice notice-error is-dismissible">';
                echo '<p><strong>WebPresser: Quota Exceeded!</strong></p>';
                echo '<p>You have reached your monthly image conversion limit.</p>';
                echo '<p><strong>Current Plan:</strong> ' . esc_html($plan_name) . ' (' . esc_html($quota) . ' images/day)</p>';
                echo '<p><strong>Usage:</strong> ' . esc_html($usage) . '/' . esc_html($quota) . ' images used this day</p>';
                if ($plan_name !== 'Premium') {
                    echo '<p><a href="' . admin_url('admin.php?page=webpresser') . '" class="button button-primary">Upgrade to Premium</a> for unlimited conversions.</p>';
                }
                echo '</div>';
                
                // Clear the transient after showing
                delete_transient('vizely_quota_exceeded');
            }
        }
    }
    
    // Get user info for notices (simpler version)
    private function get_user_info_for_notice($jwt_token) {
        $user_response = wp_remote_get(VIZELY_API_URL . '/api/user/me', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $jwt_token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 10
        ));
        
        if (is_wp_error($user_response) || wp_remote_retrieve_response_code($user_response) !== 200) {
            return array();
        }
        
        $user_data = json_decode(wp_remote_retrieve_body($user_response), true);
        if (!$user_data) {
            return array();
        }
        
        // Convert to expected format for backward compatibility
        return array(
            'plan' => $user_data['plan'] ?? array(),
            'usage' => $user_data['current_usage'] ?? 0
        );
    }
    
    // Add Site Health tests
    public function add_site_health_tests($tests) {
        $tests['direct']['vizely_quota'] = array(
            'label' => __('WebPresser Quota Status'),
            'test'  => array($this, 'site_health_quota_test'),
        );
        
        $tests['direct']['vizely_connection'] = array(
            'label' => __('WebPresser API Connection'),
            'test'  => array($this, 'site_health_connection_test'),
        );
        
        return $tests;
    }
    
    // Site Health test for quota status
    public function site_health_quota_test() {
        $jwt_token = $this->get_current_token();
        $result = array(
            'label' => __('WebPresser quota status'),
            'status' => 'good',
            'badge' => array(
                'label' => __('WebPresser'),
                'color' => 'blue',
            ),
            'description' => '',
            'actions' => '',
            'test' => 'vizely_quota',
        );
        
        if (!$jwt_token) {
            $result['status'] = 'critical';
            $result['label'] = __('WebPresser is not connected');
            $result['description'] = sprintf(
                '<p>%s</p>',
                __('WebPresser cannot connect to the API. Please check your configuration.')
            );
            return $result;
        }
        
        $user_info = $this->get_user_info_for_notice($jwt_token);
        
        if (isset($user_info['plan']) && isset($user_info['usage'])) {
            $quota = $user_info['plan']['quota'] ?? 0;
            $usage = $user_info['usage'] ?? 0;
            $plan_name = $user_info['plan']['name'] ?? 'Unknown';
            $remaining = max(0, $quota - $usage);
            $percentage = $quota > 0 ? ($usage / $quota) * 100 : 0;
            
            if ($percentage >= 100) {
                $result['status'] = 'critical';
                $result['label'] = __('WebPresser quota exceeded');
                $result['description'] = sprintf(
                    '<p>%s</p><p><strong>Plan:</strong> %s (%d images/month)<br><strong>Usage:</strong> %d/%d images used</p>',
                    __('You have reached your monthly image conversion limit. New image uploads will not be converted to WebP format.'),
                    esc_html($plan_name),
                    $quota,
                    $usage,
                    $quota
                );
                $result['actions'] = sprintf(
                    '<p><a href="%s" class="button button-primary">%s</a></p>',
                    admin_url('admin.php?page=webpresser'),
                    __('Upgrade Plan')
                );
            } elseif ($percentage >= 90) {
                $result['status'] = 'recommended';
                $result['label'] = __('WebPresser quota almost exceeded');
                $result['description'] = sprintf(
                    '<p>%s</p><p><strong>Plan:</strong> %s (%d images/month)<br><strong>Usage:</strong> %d/%d images used (%d remaining)</p>',
                    __('You are approaching your monthly image conversion limit.'),
                    esc_html($plan_name),
                    $quota,
                    $usage,
                    $quota,
                    $remaining
                );
                $result['actions'] = sprintf(
                    '<p><a href="%s" class="button">%s</a></p>',
                    admin_url('admin.php?page=webpresser'),
                    __('View WebPresser Settings')
                );
            } else {
                $result['label'] = __('WebPresser quota is healthy');
                $result['description'] = sprintf(
                    '<p>%s</p><p><strong>Plan:</strong> %s (%d images/month)<br><strong>Usage:</strong> %d/%d images used (%d remaining)</p>',
                    __('Your WebPresser image conversion quota is within normal limits.'),
                    esc_html($plan_name),
                    $quota,
                    $usage,
                    $quota,
                    $remaining
                );
            }
        } else {
            $result['status'] = 'recommended';
            $result['label'] = __('WebPresser quota information unavailable');
            $result['description'] = sprintf(
                '<p>%s</p>',
                __('Unable to retrieve quota information from WebPresser API.')
            );
        }
        
        return $result;
    }
    
    // Site Health test for API connection
    public function site_health_connection_test() {
        $result = array(
            'label' => __('WebPresser API connection'),
            'status' => 'good',
            'badge' => array(
                'label' => __('WebPresser'),
                'color' => 'blue',
            ),
            'description' => '',
            'actions' => '',
            'test' => 'vizely_connection',
        );
        
        $jwt_token = $this->get_current_token();
        
        if (!$jwt_token) {
            $result['status'] = 'critical';
            $result['label'] = __('WebPresser API connection failed');
            $result['description'] = sprintf(
                '<p>%s</p>',
                __('WebPresser cannot authenticate with the API. Image conversion is disabled.')
            );
            $result['actions'] = sprintf(
                '<p><a href="%s" class="button">%s</a></p>',
                admin_url('admin.php?page=webpresser'),
                __('Check WebPresser Settings')
            );
            return $result;
        }
        
        // Test API connectivity
        $response = wp_remote_get(VIZELY_API_URL . '/api/user/me', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $jwt_token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 10
        ));
        
        if (is_wp_error($response)) {
            $result['status'] = 'critical';
            $result['label'] = __('WebPresser API connection error');
            $result['description'] = sprintf(
                '<p>%s</p><p><strong>Error:</strong> %s</p>',
                __('Failed to connect to WebPresser API.'),
                esc_html($response->get_error_message())
            );
        } elseif (wp_remote_retrieve_response_code($response) !== 200) {
            $result['status'] = 'recommended';
            $result['label'] = __('WebPresser API response error');
            $result['description'] = sprintf(
                '<p>%s</p><p><strong>Response Code:</strong> %d</p>',
                __('WebPresser API returned an unexpected response.'),
                wp_remote_retrieve_response_code($response)
            );
        } else {
            $result['label'] = __('WebPresser API connection is healthy');
            $result['description'] = sprintf(
                '<p>%s</p>',
                __('WebPresser is successfully connected to the API and ready to convert images.')
            );
        }
        
        return $result;
    }
    
    
    public function add_webp_metadata($webp_path, $metadata) {
        // Store metadata in WordPress options table using the file path as key
        $webp_metadata = get_option('_webpresser_webp_metadata', array());
        $webp_metadata[$webp_path] = $metadata;
        update_option('_webpresser_webp_metadata', $webp_metadata);
    }

    public function remove_webp_metadata($webp_path) {
        $webp_metadata = get_option('_webpresser_webp_metadata', array());
        if (isset($webp_metadata[$webp_path])) {
            unset($webp_metadata[$webp_path]);
            update_option('_webpresser_webp_metadata', $webp_metadata);
        }
    }
    
    public function get_webp_metadata($webp_path) {
        $webp_metadata = get_option('_webpresser_webp_metadata', array());
        return isset($webp_metadata[$webp_path]) ? $webp_metadata[$webp_path] : false;
    }
    
    public function is_webp_generated_by_plugin($webp_path) {
        $metadata = $this->get_webp_metadata($webp_path);
        return $metadata && isset($metadata['is_webpresser']) && $metadata['is_webpresser'] === 'yes';
    }
    
    public function is_webp_generated_by_plugin_url($webp_url) {
        $webp_path = str_replace(wp_upload_dir()['baseurl'], wp_upload_dir()['basedir'], $webp_url);
        return $this->is_webp_generated_by_plugin($webp_path);
    }

    private function find_quality_webp_url($original_url) {
        $current_quality = get_option('vizely_quality', '80');
        
        // Get all tracked WebP images
        $tracked_webps = $this->get_all_tracked_webp_images();
        
        // Find WebP version that corresponds to the original URL
        foreach ($tracked_webps as $webp_path => $metadata) {
            if (isset($metadata['original_file'])) {
                $original_file_url = str_replace(wp_upload_dir()['basedir'], wp_upload_dir()['baseurl'], $metadata['original_file']);
                if ($original_file_url === $original_url) {
                    // Found a WebP for this original file, now check quality
                    $quality = isset($metadata['quality']) ? $metadata['quality'] : 80;
                    
                    if ($quality == $current_quality) {
                        if (file_exists($webp_path)) {
                            return str_replace(wp_upload_dir()['basedir'], wp_upload_dir()['baseurl'], $webp_path);
                        }
                    }
                }
            }
        }
        
        // No WebP found with matching quality
        return null;
    }
    
    public function get_all_tracked_webp_images() {
        $webp_metadata = get_option('_webpresser_webp_metadata', array());
        $tracked_images = array();
        
        foreach ($webp_metadata as $webp_path => $metadata) {
            if (isset($metadata['is_webpresser']) && $metadata['is_webpresser'] === 'yes') {
                $tracked_images[$webp_path] = $metadata;
            }
        }
        
        return $tracked_images;
    }
    
    public function cleanup_attachment_webps($attachment_id) {
        $attachment_file = get_attached_file($attachment_id);
        if (!$attachment_file) {
            return;
        }

        // Find and remove main WebP file
        $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $attachment_file);

        if (file_exists($webp_path)) {
            if ($this->is_webp_generated_by_plugin($webp_path)) {
                unlink($webp_path);
                $this->remove_webp_metadata($webp_path);
            }
        }

        // Also clean up thumbnail WebP files
        $metadata = wp_get_attachment_metadata($attachment_id);
        if (isset($metadata['sizes'])) {
            $base_path = dirname($attachment_file);

            foreach ($metadata['sizes'] as $size_name => $size_data) {
                $thumb_path = $base_path . '/' . $size_data['file'];
                $thumb_webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $thumb_path);

                if (file_exists($thumb_webp_path)) {
                     if ($this->is_webp_generated_by_plugin($thumb_webp_path)) {
                        unlink($thumb_webp_path);
                        $this->remove_webp_metadata($thumb_webp_path);
                    }
                }
            }
        }
    }

    public function ajax_scan_library() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        $attachments = get_posts(array(
            'post_type' => 'attachment',
            'post_mime_type' => array('image/jpeg', 'image/jpg', 'image/png'),
            'post_status' => 'inherit',
            'posts_per_page' => -1,
        ));

        $unoptimized_count = 0;
        $total_size = 0;
        $potential_savings = 0;

        foreach ($attachments as $attachment) {
            $file_path = get_attached_file($attachment->ID);
            if ($file_path && file_exists($file_path)) {
                $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $file_path);
                if (!file_exists($webp_path)) {
                    $unoptimized_count++;
                    $file_size = filesize($file_path);
                    $total_size += $file_size;
                    // Estimate potential savings at 60%
                    $potential_savings += $file_size * 0.6; 
                }
            }
        }

        wp_send_json_success(array(
            'total_images' => count($attachments),
            'unoptimized_images' => $unoptimized_count,
            'total_size_mb' => round($total_size / 1024 / 1024, 2),
            'potential_savings_mb' => round($potential_savings / 1024 / 1024, 2)
        ));
    }

    public function ajax_auto_setup() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        $result = $this->auto_setup();
        
        // Debug logging


        if ($result === 'account_exists') {
            wp_send_json_error('An account with this email already exists. Please use the "Connect Existing Account" form below with your correct password.');
        } elseif ($result === true) {
            wp_send_json_success('Account created successfully.');
        } else {
            wp_send_json_error('Failed to create account. Please try using the "Connect Existing Account" form below.');
        }
    }

    public function welcome_screen_redirect() {
        if (get_option('vizely_do_activation_redirect', false)) {
            delete_option('vizely_do_activation_redirect');
            if(!isset($_GET['activate-multi']))
            {
                wp_redirect(admin_url('admin.php?page=webpresser-setup'));
            }
        }
    }
    
    /**
     * Handle account deletion by clearing credentials and redirecting to setup
     */
    private function handle_account_deletion() {
        // Clear all authentication data
        delete_option('vizely_backend_credentials');
        delete_option('vizely_jwt_token');
        delete_option('vizely_jwt_expires');
        
        // Set a transient to show account deletion notice
        set_transient('vizely_account_deleted', true, 300); // 5 minutes
        
        // Redirect to setup page if we're in admin
        if (is_admin() && !wp_doing_ajax()) {
            wp_redirect(admin_url('admin.php?page=webpresser-setup'));
            exit;
        }
    }
    
    // Show admin notice when account is deleted
    public function account_deleted_notice() {
        if (get_transient('vizely_account_deleted')) {
            echo '<div class="notice notice-error is-dismissible">';
            echo '<p><strong>WebPresser: Account Deleted</strong></p>';
            echo '<p>Your WebPresser account has been deleted or is no longer valid. Please set up your account again.</p>';
            echo '<p><a href="' . admin_url('admin.php?page=webpresser-setup') . '" class="button button-primary">Set Up Account</a></p>';
            echo '</div>';
            
            // Clear the transient after showing
            delete_transient('vizely_account_deleted');
        }
    }
}

$webpresser_instance = new Vizely();