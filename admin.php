<?php

if (!defined('ABSPATH')) {
    exit;
}

class Vizely_Admin {
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    public function add_admin_menu() {
        add_menu_page(
            'WebPresser Settings',  // Page title
            'WebPresser',           // Menu title
            'manage_options',       // Capability
            'webpresser',          // Menu slug
            array($this, 'settings_page'), // Callback function
            'dashicons-images-alt2', // Icon (WebP/image conversion icon)
            30                      // Position (after Comments)
        );

        add_submenu_page(
            null, // No parent menu
            'WebPresser Setup',
            'WebPresser Setup',
            'manage_options',
            'vizely-setup',
            array($this, 'setup_page')
        );
    }
    
    public function admin_init() {
        register_setting('vizely_settings', 'vizely_auto_convert');
        register_setting('vizely_settings', 'vizely_serve_webp');
        register_setting('vizely_settings', 'vizely_quality');
        register_setting('vizely_settings', 'vizely_existing_email');
        register_setting('vizely_settings', 'vizely_existing_password');
        
        add_settings_section(
            'vizely_general',
            'General Settings',
            array($this, 'general_section_callback'),
            'webpresser'
        );
        
        add_settings_section(
            'vizely_account',
            'Account Connection',
            array($this, 'account_section_callback'),
            'webpresser'
        );
        
        add_settings_field(
            'vizely_auto_convert',
            'Auto Convert Images',
            array($this, 'auto_convert_field_callback'),
            'webpresser',
            'vizely_general'
        );
        
        add_settings_field(
            'vizely_serve_webp',
            'Serve WebP to Browsers',
            array($this, 'serve_webp_field_callback'),
            'webpresser',
            'vizely_general'
        );
        
        add_settings_field(
            'vizely_quality',
            'WebP Quality',
            array($this, 'quality_field_callback'),
            'webpresser',
            'vizely_general'
        );
        
        // Only show existing account fields if no account is connected
        $credentials = get_option('vizely_backend_credentials');
        if (!$credentials) {
            add_settings_field(
                'vizely_existing_email',
                'Existing Account Email',
                array($this, 'existing_email_field_callback'),
                'webpresser',
                'vizely_account'
            );
            
            add_settings_field(
                'vizely_existing_password',
                'Existing Account Password',
                array($this, 'existing_password_field_callback'),
                'webpresser',
                'vizely_account'
            );
            
            add_settings_field(
                'vizely_connect_existing',
                'Connect Account',
                array($this, 'connect_existing_field_callback'),
                'webpresser',
                'vizely_account'
            );
        }
    }
    
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'toplevel_page_webpresser' && $hook !== 'admin_page_webpresser-setup') {
            return;
        }
        
        wp_enqueue_style(
            'vizely-admin-css',
            VIZELY_PLUGIN_URL . 'admin.css',
            array(),
            VIZELY_VERSION . '.' . time()
        );
        
        wp_enqueue_script(
            'vizely-admin',
            VIZELY_PLUGIN_URL . 'admin.js',
            array('jquery'),
            VIZELY_VERSION,
            true
        );
        
        wp_localize_script('vizely-admin', 'vizely_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('vizely_nonce'),
            'admin_url' => admin_url('admin.php?page=webpresser')
        ));
        
        // Check for an active bulk job and pass its token to JS
        $active_job_token = get_option('vizely_active_bulk_job');
        if ($active_job_token) {
            wp_localize_script('vizely-admin', 'vizely_active_job', array(
                'token' => $active_job_token
            ));
        }
    }
    
    public function settings_page() {
        $setup_skipped = get_option('vizely_setup_skipped');

        if (isset($_GET['vizely_setup_skipped']) && $_GET['vizely_setup_skipped'] == '1') {
            update_option('vizely_setup_skipped', true);
            $setup_skipped = true;
        }

        $credentials = get_option('vizely_backend_credentials');

        if (!$credentials && $setup_skipped) {
            $this->render_audit_dashboard();
            return;
        }

        $jwt_token = get_option('vizely_jwt_token');
        $jwt_expires = get_option('vizely_jwt_expires', 0);
        $user_info = $this->get_user_info();
        
        ?>
        <div class="webpresser-admin">
            <div class="webpresser-header">
                <h1>WebPresser</h1>
                <p class="webpresser-tagline">Automatic WebP image conversion for better performance</p>
            </div>
            
            <?php if ($credentials): ?>
                <div class="webpresser-card">
                    <h2>Account Information</h2>
                    <div class="webpresser-status-grid">
                        <div class="webpresser-status-item">
                            <span class="webpresser-status-label">Registered Email</span>
                            <span class="webpresser-status-value"><?php echo esc_html($credentials['email']); ?></span>
                        </div>
                        <div class="webpresser-status-item">
                            <span class="webpresser-status-label">Current Plan</span>
                            <span class="webpresser-status-value">
                                <?php if ($user_info && isset($user_info['plan'])): ?>
                                    <span class="webpresser-status-icon <?php echo strtolower($user_info['plan']['name']) === 'premium' ? 'premium' : 'basic'; ?>"></span>
                                    <?php echo esc_html(ucfirst($user_info['plan']['name'])); ?> Plan
                                <?php else: ?>
                                    <span class="webpresser-status-icon basic"></span>
                                    Basic Plan
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if ($user_info && isset($user_info['plan']['quota'])): ?>
                            <?php
                            $quota = $user_info['plan']['quota'];
                            $usage = $user_info['usage']['current'];
                            $remaining = max(0, $quota - $usage);
                            $percentage = $quota > 0 ? min(100, ($usage / $quota) * 100) : 0;
                            ?>
                            <div class="webpresser-status-item">
                                <span class="webpresser-status-label">Usage</span>
                                <span class="webpresser-status-value">
                                    <?php echo number_format($usage); ?> / <?php echo number_format($quota); ?> conversions
                                    <div class="webpresser-progress-text">
                                        <?php if ($remaining > 0): ?>
                                            <?php echo $remaining; ?> conversions remaining
                                        <?php else: ?>
                                            ⚠️ Quota exceeded!
                                        <?php endif; ?>
                                    </div>
                                </span>
                            </div>
                        <?php endif; ?>
                        <div class="webpresser-status-item">
                            <span class="webpresser-status-label">Connection Status</span>
                            <span class="webpresser-status-value">
                                <?php if ($jwt_token && time() < $jwt_expires): ?>
                                    <span class="webpresser-status-icon connected"></span>
                                    Connected
                                <?php else: ?>
                                    <span class="webpresser-status-icon disconnected"></span>
                                    Disconnected
                                <?php endif; ?>
                                <span id="token-status"></span>
                            </span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php 
            // Show existing account connection section only if no account is connected
            if (!$credentials): ?>
                <div class="webpresser-card">
                    <h2>⚠️ Account Connection</h2>
                    <div class="webpresser-notice warning" style="margin-bottom: 15px;">
                        <p><strong>No account connected.</strong> Please connect an existing account or deactivate and reactivate the plugin to auto-create one.</p>
                    </div>
                    <p>If you already have a WebPresser account, you can connect it here:</p>
                    <form method="post" action="options.php">
                        <?php
                        settings_fields('vizely_settings');
                        $this->render_account_connection_section();
                        ?>
                    </form>
                </div>
            <?php endif; ?>
            
            <div class="webpresser-card">
                <h2>General Settings</h2>
                <form method="post" action="options.php">
                    <?php
                    settings_fields('vizely_settings');
                    // Only show general settings section
                    $this->render_general_settings_section();
                    submit_button('Save Changes', 'primary', 'submit', true, array('class' => 'vizely-button'));
                    ?>
                </form>
            </div>
            
            <div class="webpresser-card">
                <h2>Bulk Operations</h2>
                <p>Manage all WebP images in your media library:</p>
                
                <?php 
                $user_info = $this->get_user_info();
                $is_premium = $user_info && isset($user_info['plan']) && strtolower($user_info['plan']['name']) === 'premium';
                ?>
                
                <?php if (!$is_premium): ?>
                    <div class="webpresser-notice warning" style="margin-bottom: 15px;">
                        <p><strong>💎 Premium Feature</strong> - Bulk operations are available for Premium users only. <a href="#" onclick="alert('Contact support to upgrade!');" style="color: #667eea;">Upgrade to Premium</a></p>
                    </div>
                <?php endif; ?>
                
                <div style="margin: 20px 0;">
                    <button type="button" id="wipe-webp" class="webpresser-button"
                            style="background: #d63638; border-color: #d63638; margin-right: 10px; <?php echo !$is_premium ? 'opacity: 0.5; cursor: not-allowed;' : ''; ?>"
                            <?php echo !$is_premium ? 'disabled title="Premium Feature - Upgrade to use bulk operations"' : ''; ?>>
                        🗑️ Delete All WebP Files
                    </button>
                    <button type="button" id="generate-webp" class="webpresser-button"
                            style="<?php echo !$is_premium ? 'opacity: 0.5; cursor: not-allowed;' : ''; ?>"
                            <?php echo !$is_premium ? 'disabled title="Premium Feature - Upgrade to use bulk operations"' : ''; ?>>
                        ✨ Generate All WebP Files
                    </button>
                </div>
                
                <div style="margin: 10px 0;">
                    <label>
                        <input type="checkbox" id="overwrite-existing" <?php echo !$is_premium ? 'disabled' : ''; ?> />
                        Overwrite existing WebP files when generating
                    </label>
                    <p class="description">Check this to reconvert images that already have WebP versions.</p>
                </div>
                
                <div id="bulk-operation-progress" style="display: none;">
                    <div class="webpresser-progress">
                        <div id="progress-bar" class="webpresser-progress-bar" style="width: 0%;"></div>
                    </div>
                    <div id="progress-text" class="webpresser-progress-text">Preparing...</div>
                </div>
            </div>
            
            <div class="webpresser-card">
                <h2>📊 Usage Statistics</h2>
                <?php $this->display_stats(); ?>
            </div>
            
            <div class="webpresser-card">
                <h2>🖼️ Individual Image Conversion</h2>
                
                <div id="image-conversion-table">
                    <?php $this->display_image_conversion_table(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_jobs_table($actions) {
        if (empty($actions)) {
            echo '<p>No jobs found.</p>';
            return;
        }
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>Job ID</th>
                    <th>Hook</th>
                    <th>Arguments</th>
                    <th>Group</th>
                    <th>Priority</th>
                    <th>Scheduled Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($actions as $action_id => $action) : ?>
                    <tr>
                        <td><?php echo esc_html($action_id); ?></td>
                        <td><?php echo esc_html($action->get_hook()); ?></td>
                        <td><?php echo esc_html(json_encode($action->get_args())); ?></td>
                        <td><?php echo esc_html($action->get_group()); ?></td>
                        <td><?php echo esc_html($action->get_priority()); ?></td>
                        <td>
                            <?php 
                            try {
                                $schedule = $action->get_schedule();
                                if ($schedule && method_exists($schedule, 'get_date')) {
                                    $date = $schedule->get_date();
                                    if ($date !== null && method_exists($date, 'format')) {
                                        echo esc_html($date->format('Y-m-d H:i:s'));
                                    } else {
                                        echo 'N/A';
                                    }
                                } else {
                                    echo 'N/A';
                                }
                            } catch (Exception $e) {
                                echo 'N/A';
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    public function jobs_page() {
        ?>
        <div class="webpresser-admin">
            <div class="webpresser-header">
                <h1>🔄 WebPresser Job Status</h1>
                <p class="webpresser-tagline">Monitor background image conversion and deletion jobs</p>
            </div>
            
            <?php
            // Add manual queue runner trigger
            if (isset($_POST['run_queue']) && wp_verify_nonce($_POST['_wpnonce'], 'run_queue')) {
                if (class_exists('ActionScheduler_QueueRunner')) {
                    $runner = ActionScheduler_QueueRunner::instance();
                    $processed = $runner->run('WebPresser Manual');
                    
                    echo '<div class="webpresser-card">';
                    echo '<div class="webpresser-notice success">';
                    if ($processed > 0) {
                        echo '<p>✅ Queue runner processed ' . $processed . ' actions successfully.</p>';
                    } else {
                        echo '<p>✅ Queue runner found no pending jobs to process.</p>';
                    }
                    echo '</div>';
                    echo '</div>';
                }
            }
            ?>
            
            <div class="webpresser-card">
                <h2>🚀 Queue Management</h2>
                <p>Manually trigger the background job processor to handle pending conversions and deletions.</p>
                
                <form method="post" style="margin: 20px 0;">
                    <?php wp_nonce_field('run_queue'); ?>
                    <input type="hidden" name="run_queue" value="1">
                    <button type="submit" class="webpresser-button" style="background: #2271b1; border-color: #2271b1; padding: 12px 24px; font-size: 14px; font-weight: 600; border-radius: 4px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                        <span style="margin-right: 8px;">⚡</span>
                        Process Background Jobs
                    </button>
                    <span class="description">Execute all pending background jobs immediately</span>
                </form>
            </div>
            
            <?php
            // Get job statistics and display them
            $this->display_job_statistics();
            
            // Display active jobs table
            $this->display_active_jobs();
            
            // Display recent completed jobs
            $this->display_recent_jobs();
            ?>
        </div>
        <?php
    }
    
    private function display_job_statistics() {
        // Get job counts by status and type
        $conversion_stats = $this->get_job_stats('vizely-conversions');
        $deletion_stats = $this->get_job_stats('vizely-deletions');
        
        ?>
        <div class="webpresser-card">
            <h2>📊 Job Statistics</h2>
            <div class="webpresser-status-grid">
                <div class="webpresser-status-item">
                    <span class="webpresser-status-label">🖼️ Pending Conversions</span>
                    <span class="webpresser-status-value">
                        <span class="webpresser-status-icon pending"></span>
                        <?php echo $conversion_stats['pending']; ?> jobs
                    </span>
                </div>
                <div class="webpresser-status-item">
                    <span class="webpresser-status-label">⚡ In Progress</span>
                    <span class="webpresser-status-value">
                        <span class="webpresser-status-icon in-progress"></span>
                        <?php echo $conversion_stats['in-progress'] + $deletion_stats['in-progress']; ?> jobs
                    </span>
                </div>
                <div class="webpresser-status-item">
                    <span class="webpresser-status-label">✅ Completed Today</span>
                    <span class="webpresser-status-value">
                        <span class="webpresser-status-icon completed"></span>
                        <?php echo $conversion_stats['completed'] + $deletion_stats['completed']; ?> jobs
                    </span>
                </div>
                <div class="webpresser-status-item">
                    <span class="webpresser-status-label">❌ Failed Jobs</span>
                    <span class="webpresser-status-value">
                        <span class="webpresser-status-icon failed"></span>
                        <?php echo $conversion_stats['failed'] + $deletion_stats['failed']; ?> jobs
                    </span>
                </div>
            </div>
        </div>
        <?php
    }
    
    private function get_job_stats($group) {
        $stats = array(
            'pending' => 0,
            'in-progress' => 0,
            'completed' => 0,
            'failed' => 0
        );
        
        foreach ($stats as $status => &$count) {
            try {
                $actions = as_get_scheduled_actions(array('status' => $status, 'group' => $group));
                $count = count($actions);
            } catch (Exception $e) {
                $count = 0;
            }
        }
        
        return $stats;
    }
    
    private function display_active_jobs() {
        // Get active jobs (pending and in-progress)
        $active_jobs = array();
        
        try {
            $pending_conversions = as_get_scheduled_actions(array('status' => 'pending', 'group' => 'vizely-conversions'));
            $in_progress_conversions = as_get_scheduled_actions(array('status' => 'in-progress', 'group' => 'vizely-conversions'));
            $pending_deletions = as_get_scheduled_actions(array('status' => 'pending', 'group' => 'vizely-deletions'));
            $in_progress_deletions = as_get_scheduled_actions(array('status' => 'in-progress', 'group' => 'vizely-deletions'));
            
            $active_jobs = array_merge($pending_conversions, $in_progress_conversions, $pending_deletions, $in_progress_deletions);
        } catch (Exception $e) {
            // Handle error silently
        }
        
        ?>
        <div class="webpresser-card">
            <h2>🔄 Active Jobs</h2>
            <?php if (empty($active_jobs)): ?>
                <p>No active jobs at the moment. All background tasks are up to date! 🎉</p>
            <?php else: ?>
                <div class="webpresser-job-table">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Details</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Sort jobs by creation date (newest first)
                            usort($active_jobs, function($a, $b) {
                                try {
                                    $schedule_a = $a->get_schedule();
                                    $schedule_b = $b->get_schedule();
                                    
                                    $date_a = $schedule_a && method_exists($schedule_a, 'get_date') ? $schedule_a->get_date() : null;
                                    $date_b = $schedule_b && method_exists($schedule_b, 'get_date') ? $schedule_b->get_date() : null;
                                    
                                    if ($date_a && $date_b) {
                                        return $date_b->getTimestamp() - $date_a->getTimestamp();
                                    }
                                    return 0;
                                } catch (Exception $e) {
                                    return 0;
                                }
                            });
                            
                            foreach ($active_jobs as $action_id => $action): 
                                $args = $action->get_args();
                                $hook = $action->get_hook();
                                
                                // Get status safely - Action Scheduler objects may not have get_status() method
                                $status = 'unknown';
                                // Get status based on the Action Scheduler class type
                                $status = 'unknown';
                                if ($action instanceof ActionScheduler_FinishedAction) {
                                    $status = 'complete';
                                } elseif ($action instanceof ActionScheduler_CanceledAction) {
                                    $status = 'cancelled';
                                } elseif ($action instanceof ActionScheduler_NullAction) {
                                    $status = 'missing';
                                } else {
                                    // Regular action - check if it's in progress
                                    $status = 'pending';
                                    if (as_has_scheduled_action($hook, $args, 'vizely-conversions') || 
                                        as_has_scheduled_action($hook, $args, 'vizely-deletions')) {
                                        $status = 'in-progress';
                                    }
                                }
                                
                                // Determine job type and emoji
                                $job_type = '';
                                $emoji = '';
                                if ($hook === 'vizely_convert_image') {
                                    $job_type = 'Image Conversion';
                                    $emoji = '🖼️';
                                } elseif ($hook === 'vizely_delete_image') {
                                    $job_type = 'File Deletion';
                                    $emoji = '🗑️';
                                } elseif ($hook === 'vizely_bulk_delete_images') {
                                    $job_type = 'Bulk File Deletion';
                                    $emoji = '🗑️🗑️';
                                } elseif ($hook === 'vizely_bulk_convert_images') {
                                    $job_type = 'Bulk Image Conversion';
                                    $emoji = '🖼️🖼️';
                                } else {
                                    $job_type = 'Unknown';
                                    $emoji = '❓';
                                }
                                
                                // Status styling
                                $status_emoji = '';
                                $status_class = '';
                                switch ($status) {
                                    case 'pending':
                                        $status_emoji = '⏳';
                                        $status_class = 'pending';
                                        break;
                                    case 'in-progress':
                                        $status_emoji = '⚡';
                                        $status_class = 'in-progress';
                                        break;
                                    default:
                                        $status_emoji = '❓';
                                        $status_class = 'unknown';
                                }
                                
                                // Get creation/completion date
                                $created_date = 'N/A';
                                $debug_info = array();
                                try {
                                    // Comprehensive debug information
                                    $debug_info['action_id'] = $action_id;
                                    $debug_info['hook'] = $action->get_hook();
                                    $debug_info['status'] = $status;
                                    
                                    // Check what type of object we have
                                    $debug_info['object_class'] = get_class($action);
                                    
                                    // Check available methods
                                    $available_methods = array();
                                    $methods_to_check = array('get_id', 'get_hook', 'get_args', 'get_schedule', 'get_date', 'get_timestamp', 'get_status');
                                    foreach ($methods_to_check as $method) {
                                        if (method_exists($action, $method)) {
                                            $available_methods[] = $method;
                                        }
                                    }
                                    $debug_info['available_methods'] = implode(', ', $available_methods);
                                    
                                    // Check Action Scheduler store
                                    $store = ActionScheduler_Store::instance();
                                    $debug_info['store_class'] = get_class($store);
                                    $debug_info['store_methods'] = method_exists($store, 'get_date') ? 'get_date available' : 'get_date not available';
                                    
                                    // For completed jobs, show completion date (last_attempt_gmt)
                                    // For pending/in-progress jobs, show creation date
                                    if ($status === 'complete' || $status === 'failed') {
                                        $debug_info['date_type'] = 'completion';
                                        // Get completion date using Action Scheduler's built-in method
                                        if ($store && method_exists($store, 'get_date')) {
                                            try {
                                                $date = $store->get_date($action_id);
                                                $debug_info['store_date_result'] = $date ? 'date object returned' : 'null returned';
                                                if ($date && method_exists($date, 'format')) {
                                                    $created_date = $date->format('M j, Y g:i A');
                                                    $debug_info['final_date'] = $created_date;
                                                }
                                            } catch (Exception $e) {
                                                $debug_info['store_date_error'] = $e->getMessage();
                                            }
                                        }
                                    } else {
                                        $debug_info['date_type'] = 'creation';
                                        // For pending/in-progress jobs, try to get creation date
                                        if (method_exists($action, 'get_date')) {
                                            $date = $action->get_date();
                                            $debug_info['action_get_date'] = $date ? 'date object returned' : 'null returned';
                                            if ($date !== null && method_exists($date, 'format')) {
                                                $created_date = $date->format('M j, Y g:i A');
                                                $debug_info['final_date'] = $created_date;
                                            }
                                        } elseif (method_exists($action, 'get_timestamp')) {
                                            $timestamp = $action->get_timestamp();
                                            $debug_info['action_get_timestamp'] = $timestamp ? 'timestamp returned' : 'null returned';
                                            if ($timestamp) {
                                                $created_date = date('M j, Y g:i A', $timestamp);
                                                $debug_info['final_date'] = $created_date;
                                            }
                                        } elseif (method_exists($action, 'get_schedule')) {
                                            $schedule = $action->get_schedule();
                                            $debug_info['schedule_class'] = $schedule ? get_class($schedule) : 'null';
                                            if ($schedule && method_exists($schedule, 'get_date')) {
                                                $date = $schedule->get_date();
                                                $debug_info['schedule_get_date'] = $date ? 'date object returned' : 'null returned';
                                                if ($date !== null && method_exists($date, 'format')) {
                                                    $created_date = $date->format('M j, Y g:i A');
                                                    $debug_info['final_date'] = $created_date;
                                                }
                                            }
                                        }
                                    }
                                    
                                    // If still N/A, try to get from action ID
                                    if ($created_date === 'N/A') {
                                        $created_date = 'Recent';
                                        $debug_info['fallback'] = 'used Recent';
                                    }
                                    
                                } catch (Exception $e) {
                                    $debug_info['error'] = $e->getMessage();
                                }
                                
                                // Always show debug info for now
                                if ($created_date === 'Recent') {
                                    $created_date = 'Recent (Debug: ' . json_encode($debug_info) . ')';
                                } elseif ($created_date === 'N/A') {
                                    $created_date = 'N/A (Debug: ' . json_encode($debug_info) . ')';
                                }
                            ?>
                            <tr>
                                <td>
                                    <span style="font-size: 18px; margin-right: 8px;"><?php echo $emoji; ?></span>
                                    <?php echo esc_html($job_type); ?>
                                </td>
                                <td>
                                    <span class="webpresser-job-status <?php echo $status_class; ?>">
                                        <?php echo $status_emoji; ?> <?php echo ucfirst($status); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (isset($args['attachment_id'])): ?>
                                        Attachment ID: <?php echo esc_html($args['attachment_id']); ?>
                                        <?php if (isset($args['overwrite']) && $args['overwrite']): ?>
                                            <span style="color: #d63638;">(Overwrite)</span>
                                        <?php endif; ?>
                                    <?php elseif (isset($args['webp_path'])): ?>
                                        <?php echo esc_html(basename($args['webp_path'])); ?>
                                    <?php elseif (isset($args['webp_paths'])): ?>
                                        <?php echo count($args['webp_paths']); ?> WebP files
                                    <?php elseif (isset($args['attachments'])): ?>
                                        <?php echo count($args['attachments']); ?> images
                                    <?php else: ?>
                                        <em>No details available</em>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($created_date); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    private function display_recent_jobs() {
        // Get recent completed and failed jobs
        $recent_jobs = array();
        
        try {
            $completed_conversions = as_get_scheduled_actions(array('status' => 'complete', 'group' => 'vizely-conversions', 'per_page' => 10));
            $failed_conversions = as_get_scheduled_actions(array('status' => 'failed', 'group' => 'vizely-conversions', 'per_page' => 5));
            $completed_deletions = as_get_scheduled_actions(array('status' => 'complete', 'group' => 'vizely-deletions', 'per_page' => 10));
            $failed_deletions = as_get_scheduled_actions(array('status' => 'failed', 'group' => 'vizely-deletions', 'per_page' => 5));
            
            $recent_jobs = array_merge($completed_conversions, $failed_conversions, $completed_deletions, $failed_deletions);
        } catch (Exception $e) {
            // Handle error silently
        }
        
        if (empty($recent_jobs)) {
            return;
        }
        
        ?>
        <div class="webpresser-card">
            <h2>📋 Recent Job History</h2>
            <div class="webpresser-job-table">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Result</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Sort jobs by creation date (newest first)
                        usort($recent_jobs, function($a, $b) {
                            try {
                                $schedule_a = $a->get_schedule();
                                $schedule_b = $b->get_schedule();
                                
                                $date_a = $schedule_a && method_exists($schedule_a, 'get_date') ? $schedule_a->get_date() : null;
                                $date_b = $schedule_b && method_exists($schedule_b, 'get_date') ? $schedule_b->get_date() : null;
                                
                                if ($date_a && $date_b) {
                                    return $date_b->getTimestamp() - $date_a->getTimestamp();
                                }
                                return 0;
                            } catch (Exception $e) {
                                return 0;
                            }
                        });
                        
                        foreach ($recent_jobs as $action_id => $action): 
                            $args = $action->get_args();
                            $hook = $action->get_hook();
                            
                            // Get status safely - Action Scheduler objects may not have get_status() method
                            $status = 'unknown';
                            // Get status based on the Action Scheduler class type
                            $status = 'unknown';
                            if ($action instanceof ActionScheduler_FinishedAction) {
                                $status = 'complete';
                            } elseif ($action instanceof ActionScheduler_CanceledAction) {
                                $status = 'cancelled';
                            } elseif ($action instanceof ActionScheduler_NullAction) {
                                $status = 'missing';
                            } else {
                                // Regular action - check if it's in progress
                                $status = 'pending';
                                if (as_has_scheduled_action($hook, $args, 'vizely-conversions') || 
                                    as_has_scheduled_action($hook, $args, 'vizely-deletions')) {
                                    $status = 'in-progress';
                                }
                            }
                            
                            // Determine job type and emoji
                            $job_type = '';
                            $emoji = '';
                            if ($hook === 'vizely_convert_image') {
                                $job_type = 'Image Conversion';
                                $emoji = '🖼️';
                            } elseif ($hook === 'vizely_delete_image') {
                                $job_type = 'File Deletion';
                                $emoji = '🗑️';
                            } elseif ($hook === 'vizely_bulk_delete_images') {
                                $job_type = 'Bulk File Deletion';
                                $emoji = '🗑️🗑️';
                            } elseif ($hook === 'vizely_bulk_convert_images') {
                                $job_type = 'Bulk Image Conversion';
                                $emoji = '🖼️🖼️';
                } else {
                                $job_type = 'Unknown';
                                $emoji = '❓';
                            }
                            
                            // Status styling
                            $status_emoji = '';
                            $status_class = '';
                            switch ($status) {
                                case 'complete':
                                    $status_emoji = '✅';
                                    $status_class = 'completed';
                                    break;
                                case 'failed':
                                    $status_emoji = '❌';
                                    $status_class = 'failed';
                                    break;
                                default:
                                    $status_emoji = '❓';
                                    $status_class = 'unknown';
                            }
                            
                                                        // Get creation/completion date
                            $created_date = 'N/A';
                            $debug_info = array();
                            try {
                                // Comprehensive debug information
                                $debug_info['action_id'] = $action_id;
                                $debug_info['hook'] = $action->get_hook();
                                $debug_info['status'] = $status;
                                
                                // Check what type of object we have
                                $debug_info['object_class'] = get_class($action);
                                
                                // Check available methods
                                $available_methods = array();
                                $methods_to_check = array('get_id', 'get_hook', 'get_args', 'get_schedule', 'get_date', 'get_timestamp', 'get_status');
                                foreach ($methods_to_check as $method) {
                                    if (method_exists($action, $method)) {
                                        $available_methods[] = $method;
                                    }
                                }
                                $debug_info['available_methods'] = implode(', ', $available_methods);
                                
                                // Check Action Scheduler store
                                $store = ActionScheduler_Store::instance();
                                $debug_info['store_class'] = get_class($store);
                                $debug_info['store_methods'] = method_exists($store, 'get_date') ? 'get_date available' : 'get_date not available';
                                
                                // For completed jobs, show completion date (last_attempt_gmt)
                                // For pending/in-progress jobs, show creation date
                                if ($status === 'complete' || $status === 'failed') {
                                    $debug_info['date_type'] = 'completion';
                                    // Get completion date using Action Scheduler's built-in method
                                    if ($store && method_exists($store, 'get_date')) {
                                        try {
                                            $date = $store->get_date($action_id);
                                            $debug_info['store_date_result'] = $date ? 'date object returned' : 'null returned';
                                            if ($date && method_exists($date, 'format')) {
                                                $created_date = $date->format('M j, Y g:i A');
                                            }
                                        } catch (Exception $e) {
                                            $debug_info['store_date_error'] = $e->getMessage();
                                        }
                                    }
                                } else {
                                    $debug_info['date_type'] = 'creation';
                                    // For pending/in-progress jobs, try to get creation date
                                    if (method_exists($action, 'get_date')) {
                                        $date = $action->get_date();
                                        if ($date !== null && method_exists($date, 'format')) {
                                            $created_date = $date->format('M j, Y g:i A');
                                        }
                                    } elseif (method_exists($action, 'get_timestamp')) {
                                        $timestamp = $action->get_timestamp();
                                        if ($timestamp) {
                                            $created_date = date('M j, Y g:i A', $timestamp);
                                        }
                                    } elseif (method_exists($action, 'get_schedule')) {
                                        $schedule = $action->get_schedule();
                                        if ($schedule && method_exists($schedule, 'get_date')) {
                                            $date = $schedule->get_date();
                                            if ($date !== null && method_exists($date, 'format')) {
                                                $created_date = $date->format('M j, Y g:i A');
                                            }
                                        }
                                    }
                                }
                                
                                // If still N/A, try to get from action ID
                                if ($created_date === 'N/A') {
                                    $created_date = 'Recent';
                                    $debug_info['fallback'] = 'used Recent';
                                }
                                
                            } catch (Exception $e) {
                                $debug_info['error'] = $e->getMessage();
                            }
                            
                            // Always show debug info for now
                            if ($created_date === 'Recent') {
                                $created_date = 'Recent (Debug: ' . json_encode($debug_info) . ')';
                            } elseif ($created_date === 'N/A') {
                                $created_date = 'N/A (Debug: ' . json_encode($debug_info) . ')';
                            }
                            
                            // Get result details
                            $result_details = '';
                            if ($status === 'complete') {
                                if ($hook === 'vizely_convert_image') {
                                    $result_details = 'Image converted successfully';
                                } elseif ($hook === 'vizely_delete_image') {
                                    $result_details = 'File deleted successfully';
                                } elseif ($hook === 'vizely_bulk_delete_images') {
                                    $file_count = isset($args['webp_paths']) ? count($args['webp_paths']) : 0;
                                    $result_details = "Bulk deletion completed - {$file_count} files processed";
                                } elseif ($hook === 'vizely_bulk_convert_images') {
                                    $file_count = isset($args['attachments']) ? count($args['attachments']) : 0;
                                    $result_details = "Bulk conversion completed - {$file_count} images processed";
                                }
                            } elseif ($status === 'failed') {
                                $result_details = 'Job failed - will retry automatically';
                            }
                        ?>
                        <tr>
                            <td>
                                <span style="font-size: 18px; margin-right: 8px;"><?php echo $emoji; ?></span>
                                <?php echo esc_html($job_type); ?>
                            </td>
                            <td>
                                <span class="webpresser-job-status <?php echo $status_class; ?>">
                                    <?php echo $status_emoji; ?> <?php echo ucfirst($status); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html($result_details); ?></td>
                            <td><?php echo esc_html($created_date); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
    
    public function general_section_callback() {
        echo '<p>Configure WebPresser image conversion settings.</p>';
    }
    
    public function account_section_callback() {
        echo '<p>If you already have a WebPresser account, you can connect it here instead of using the auto-created account.</p>';
    }
    
    private function render_general_settings_section() {
        // Manually render only the general settings section
        echo '<table class="form-table" role="presentation">';
        
        // Auto Convert field
        echo '<tr>';
        echo '<th scope="row">Auto Convert Images</th>';
        echo '<td>';
        $this->auto_convert_field_callback();
        echo '</td>';
        echo '</tr>';
        
        // Serve WebP field
        echo '<tr>';
        echo '<th scope="row">Serve WebP to Browsers</th>';
        echo '<td>';
        $this->serve_webp_field_callback();
        echo '</td>';
        echo '</tr>';
        
        // Quality field
        echo '<tr>';
        echo '<th scope="row">WebP Quality</th>';
        echo '<td>';
        $this->quality_field_callback();
        echo '</td>';
        echo '</tr>';
        
        echo '</table>';
    }
    
    private function render_account_connection_section() {
        // Manually render only the account connection fields
        echo '<table class="form-table" role="presentation">';
        
        // Email field
        echo '<tr>';
        echo '<th scope="row">Existing Account Email</th>';
        echo '<td>';
        $this->existing_email_field_callback();
        echo '</td>';
        echo '</tr>';
        
        // Password field
        echo '<tr>';
        echo '<th scope="row">Existing Account Password</th>';
        echo '<td>';
        $this->existing_password_field_callback();
        echo '</td>';
        echo '</tr>';
        
        // Connect button
        echo '<tr>';
        echo '<th scope="row">Connect Account</th>';
        echo '<td>';
        $this->connect_existing_field_callback();
        echo '</td>';
        echo '</tr>';
        
        echo '</table>';
    }
    
    
    public function auto_convert_field_callback() {
        $auto_convert = get_option('vizely_auto_convert', '1');
        echo '<input type="checkbox" name="vizely_auto_convert" value="1" ' . checked('1', $auto_convert, false) . ' />';
        echo '<label for="vizely_auto_convert">Automatically convert uploaded images to WebP</label>';
    }
    
    public function serve_webp_field_callback() {
        $serve_webp = get_option('vizely_serve_webp', '1');
        echo '<input type="checkbox" name="vizely_serve_webp" value="1" ' . checked('1', $serve_webp, false) . ' />';
        echo '<label for="vizely_serve_webp">Serve WebP images to supported browsers</label>';
    }
    
    public function quality_field_callback() {
        $current_quality = get_option('vizely_quality', '80');
        $user_info = $this->get_user_info();
        $is_premium = $user_info && isset($user_info['plan']) && strtolower($user_info['plan']['name']) === 'premium';
        
        echo '<select name="vizely_quality" id="vizely_quality" class="webpresser-quality-dropdown">';
        
        // Always available option
        echo '<option value="80"' . selected('80', $current_quality, false) . '>Standard Quality (80%)</option>';
        
        if ($is_premium) {
            echo '<option value="90"' . selected('90', $current_quality, false) . '>High Quality (90%)</option>';
            echo '<option value="100"' . selected('100', $current_quality, false) . '>Lossless (100%)</option>';
        } else {
            echo '<option value="90" disabled>High Quality (90%) - Premium Only</option>';
            echo '<option value="100" disabled>Lossless (100%) - Premium Only</option>';
        }
        
        echo '</select>';
        
        if (!$is_premium) {
            echo '<p class="description">Upgrade to Premium for higher quality options. <a href="#" onclick="alert(\'Contact support to upgrade!\')" style="color: #667eea;">Learn more</a></p>';
        }
    }
    
    
    public function display_stats() {
        global $webpresser_instance;
        
        // Get all WebP images tracked by the plugin
        $tracked_webps = $webpresser_instance->get_all_tracked_webp_images();
        
        $webp_images = count($tracked_webps);
        $total_space_saved = 0;
        $total_original_size = 0;
        $total_webp_size = 0;
        
        // Track unique original images to avoid double counting thumbnails
        $unique_originals = array();
        $main_image_savings = array();
        
        foreach ($tracked_webps as $webp_path => $metadata) {
            // Get WebP file size from actual file
            $webp_size = 0;
            if (file_exists($webp_path)) {
                $webp_size = filesize($webp_path);
            }
            
            // Get original file size - try metadata first, then actual file
            $original_size = 0;
            if (isset($metadata['original_size'])) {
                $original_size = $metadata['original_size'];
            } elseif (isset($metadata['original_file']) && file_exists($metadata['original_file'])) {
                $original_size = filesize($metadata['original_file']);
            }
            
            // Always count towards total sizes (includes thumbnails)
            if ($webp_size > 0) {
                $total_webp_size += $webp_size;
            }
            if ($original_size > 0) {
                $total_original_size += $original_size;
            }
            
            // For space savings calculation, only count main images (not thumbnails)
            if (isset($metadata['original_file'])) {
                $original_file = $metadata['original_file'];
                
                // Check if this is a thumbnail by looking for size patterns in filename
                $is_thumbnail = isset($metadata['type']) && $metadata['type'] === 'thumbnail';
                
                if (!$is_thumbnail) {
                    // This is a main image, not a thumbnail
                    if (!isset($unique_originals[$original_file])) {
                        $unique_originals[$original_file] = true;
                        
                        if ($original_size > 0 && $webp_size > 0) {
                            $main_image_savings[$original_file] = ($original_size - $webp_size);
                        }
                    }
                }
            }
        }
        
        // Calculate space saved from main images only
        $total_space_saved = array_sum($main_image_savings);
        
        // Count unique original images that have been converted
        $converted_originals = count($unique_originals);
        
        ?>
        <div class="webpresser-detailed-stats">
            <table class="form-table">
                <tr>
                    <th scope="row">Original Images Converted</th>
                    <td><?php echo number_format($converted_originals); ?> files</td>
                </tr>
                <tr>
                    <th scope="row">Total WebP Files</th>
                    <td><?php echo number_format($webp_images); ?> files</td>
                </tr>
                <tr>
                    <th scope="row">Total WebP Size</th>
                    <td><?php echo $this->format_bytes($total_webp_size); ?></td>
                </tr>
                <tr>
                    <th scope="row">Total Original Size</th>
                    <td><?php echo $this->format_bytes($total_original_size); ?></td>
                </tr>
                <tr>
                    <th scope="row">Total Space Saved</th>
                    <td>
                        <strong style="color: #00a32a;"><?php echo $this->format_bytes($total_space_saved); ?></strong>
                        <?php if ($total_original_size > 0): ?>
                            <span style="color: #666;">
                                (<?php echo round(($total_space_saved / $total_original_size) * 100, 1); ?>% reduction)
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
            
        </div>
        <?php
    }
    
    private function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
    
    private function has_images() {
        $upload_dir = wp_upload_dir();
        $basedir = $upload_dir['basedir'];
        
        if (!is_dir($basedir)) {
            return false;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basedir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $extension = strtolower($file->getExtension());
                if (in_array($extension, array('jpg', 'jpeg', 'png'))) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    public function display_image_conversion_table() {
        global $webpresser_instance;
        
        // Get search parameter
        $search = isset($_GET['vizely_search']) ? sanitize_text_field($_GET['vizely_search']) : '';
        
        // Get pagination parameters
        $paged = isset($_GET['vizely_page']) ? max(1, intval($_GET['vizely_page'])) : 1;
        $per_page = 20;
        $offset = ($paged - 1) * $per_page;
        
        // Build query args
        $query_args = array(
            'post_type' => 'attachment',
            'post_mime_type' => array('image/jpeg', 'image/jpg', 'image/png'),
            'posts_per_page' => -1,
            'fields' => 'ids'
        );
        
        // Add search filter
        if (!empty($search)) {
            $query_args['s'] = $search;
        }
        
        // Get total count for pagination
        $total_attachments = get_posts($query_args);
        $total_count = count($total_attachments);
        $total_pages = ceil($total_count / $per_page);
        
        // Get current page images
        $query_args['posts_per_page'] = $per_page;
        $query_args['offset'] = $offset;
        $query_args['orderby'] = 'date';
        $query_args['order'] = 'DESC';
        
        unset($query_args['fields']); // Remove fields to get full objects
        
        $attachments = get_posts($query_args);
        
        // Sort by filesize by default (decreasing order)
        usort($attachments, function($a, $b) {
            $a_size = filesize(get_attached_file($a->ID));
            $b_size = filesize(get_attached_file($b->ID));
            return $b_size - $a_size; // Decreasing order
        });
        
        if (empty($attachments)) {
            echo '<p>No convertible images found in your media library.</p>';
            return;
        }
        
        ?>
        <style>
        .webpresser-conversion-table {
            width: 100%;
            border-spacing: 0;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid #c3c4c7;
            margin-top: 15px;
        }
        .webpresser-conversion-table th {
            background: #f6f7f7;
            border-bottom: 1px solid #c3c4c7;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            color: #1d2327;
            font-size: 13px;
        }
        .webpresser-conversion-table td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f1;
            vertical-align: middle;
        }
        .webpresser-conversion-table tbody tr:hover {
            background-color: #f6f7f7;
        }
        .webpresser-conversion-table img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #c3c4c7;
        }
        .webpresser-conversion-table th:nth-child(1) { width: 12%; }
        .webpresser-conversion-table th:nth-child(2) { width: 25%; }
        .webpresser-conversion-table th:nth-child(3) { width: 15%; }
        .webpresser-conversion-table th:nth-child(4) { width: 15%; }
        .webpresser-conversion-table th:nth-child(5) { width: 12%; }
        .webpresser-conversion-table th:nth-child(6) { width: 21%; }
        .webpresser-convert-btn {
            background: #2271b1;
            color: #fff;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
            transition: all 0.2s ease;
        }
        .webpresser-convert-btn:hover {
            background: #135e96;
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .webpresser-convert-btn:disabled {
            background: #E5E5EA;
            color: #8E8E93;
            cursor: default;
            transform: none;
            box-shadow: none;
        }
        .webpresser-status-converted {
            color: #00a32a;
            font-weight: 600;
        }
        .webpresser-status-not-converted {
            color: #d63638;
            font-weight: 600;
        }
        .webpresser-filename {
            font-weight: 600;
            color: #1d2327;
        }
        .webpresser-delete-btn {
            background: #FF3B30;
            color: #fff;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
            margin-left: 6px;
            transition: all 0.2s ease;
        }
        .webpresser-delete-btn:hover {
            background: #D70015;
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .webpresser-delete-btn:disabled {
            background: #E5E5EA;
            color: #8E8E93;
            cursor: default;
            transform: none;
            box-shadow: none;
        }
        .webpresser-search-container {
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .webpresser-search-input {
            flex: 1;
            max-width: 300px;
            padding: 8px 12px;
            border: 1px solid #c3c4c7;
            border-radius: 3px;
            font-size: 14px;
        }
        .webpresser-search-btn {
            background: #2271b1;
            color: #fff;
            border: 1px solid #2271b1;
            padding: 8px 16px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }
        .webpresser-search-btn:hover {
            background: #135e96;
            border-color: #135e96;
            color: #fff;
        }
        .webpresser-pagination {
            margin-top: 20px;
            text-align: center;
        }
        .webpresser-pagination .page-numbers {
            display: inline-block;
            padding: 8px 12px;
            margin: 0 2px;
            border: 1px solid #c3c4c7;
            background: #fff;
            color: #2271b1;
            text-decoration: none;
            border-radius: 3px;
        }
        .webpresser-pagination .page-numbers.current {
            background: #2271b1;
            color: #fff;
            border-color: #2271b1;
        }
        .webpresser-pagination .page-numbers:hover {
            background: #f6f7f7;
        }
        .webpresser-file-size {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 11px;
            color: #666;
        }
        .file-size-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2px;
        }
        .file-size-row:last-child {
            margin-bottom: 0;
        }
        .file-size-label {
            color: #8E8E93;
            font-weight: 400;
        }
        .file-size-value {
            color: #1D1D1F;
            font-weight: 500;
        }
        .file-size-row.saved .file-size-value {
            color: #34C759;
            font-weight: 600;
        }
        .sortable-header {
            color: #2271b1;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 4px;
            transition: color 0.2s ease;
        }
        .sortable-header:hover {
            color: #135e96;
        }
        .sort-indicator {
            font-size: 10px;
            color: #2271b1;
        }
        .webpresser-table-actions {
            background: #f6f7f7;
            padding: 15px;
            border-radius: 4px;
            border: 1px solid #c3c4c7;
            margin-bottom: 20px;
        }
        .webpresser-table-actions .webpresser-button {
            margin-right: 10px;
            font-size: 13px;
            font-weight: 600;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .webpresser-table-actions .webpresser-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .webpresser-table-actions .webpresser-button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        .webpresser-image-checkbox {
            margin: 0 !important;
        }
        </style>
        
        <!-- Search Form -->
        <div class="webpresser-search-container">
            <input type="text" 
                   id="webpresser-search-input"
                   class="webpresser-search-input" 
                   placeholder="Search images..." 
                   value="<?php echo esc_attr($search); ?>">
            <button type="button" id="webpresser-clear-search" class="webpresser-search-btn" style="display: none;">❌ Clear</button>
        </div>
        
        <!-- Bulk Actions for Table -->
        <div class="webpresser-table-actions" style="margin: 15px 0; display: flex; gap: 10px; align-items: center;">
            <button type="button" id="webpresser-convert-all" class="webpresser-button" style="background: #2271b1; border-color: #2271b1;">
                ⚡ Convert All Images
            </button>
            <button type="button" id="webpresser-select-all" class="webpresser-button" style="background: #6c757d; border-color: #6c757d;">
                ☑️ Select All
            </button>
            <button type="button" id="webpresser-convert-selected" class="webpresser-button" style="background: #28a745; border-color: #28a745; display: none;">
                ⚡ Convert Selected
            </button>
            <span id="webpresser-selected-count" style="color: #666; font-size: 13px;"></span>
        </div>
        
        <?php
        // Helper function for sort URLs
        function get_sort_url($sort_by, $current_sort, $current_order, $search) {
            $new_order = ($current_sort === $sort_by && $current_order === 'ASC') ? 'DESC' : 'ASC';
            return add_query_arg(array(
                'vizely_sort' => $sort_by,
                'vizely_order' => $new_order,
                'vizely_search' => $search
            ), admin_url('admin.php?page=webpresser'));
        }
        ?>
        
        <table class="webpresser-conversion-table">
            <thead>
                <tr>
                    <th style="width: 5%;">
                        <input type="checkbox" id="webpresser-select-all-checkbox" style="margin: 0;">
                    </th>
                    <th>🖼️ Image</th>
                    <th>📄 Filename</th>
                    <th>💾 File Size</th>
                    <th>📊 Status</th>
                    <th>⚙️ Quality</th>
                    <th>🎛️ Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attachments as $attachment): 
                    $file_path = get_attached_file($attachment->ID);
                    $filename = basename($file_path);
                    $thumbnail_url = wp_get_attachment_image_url($attachment->ID, 'thumbnail');
                    
                    // Check if WebP version exists and was generated by plugin
                    $webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $file_path);
                    $is_converted = $webpresser_instance->is_webp_generated_by_plugin($webp_path);
                    
                    // Get current quality setting and converted quality
                    $current_setting = get_option('vizely_quality', '80');
                    $converted_quality = null;
                    $original_size = file_exists($file_path) ? filesize($file_path) : 0;
                    $webp_size = 0;
                    
                    if ($is_converted) {
                        $metadata = $webpresser_instance->get_webp_metadata($webp_path);
                        if ($metadata && isset($metadata['quality'])) {
                            $converted_quality = $metadata['quality'];
                        }
                        if (file_exists($webp_path)) {
                            $webp_size = filesize($webp_path);
                        }
                    }
                ?>
                <tr>
                    <td>
                        <input type="checkbox" class="webpresser-image-checkbox" value="<?php echo $attachment->ID; ?>" style="margin: 0;">
                    </td>
                    <td>
                        <?php if ($thumbnail_url): ?>
                            <img src="<?php echo esc_url($thumbnail_url); ?>" alt="<?php echo esc_attr($filename); ?>" />
                        <?php else: ?>
                            <div style="width: 60px; height: 60px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; border-radius: 4px;">
                                📷
                            </div>
                        <?php endif; ?>
                    </td>
                    <td><span class="webpresser-filename"><?php echo esc_html($filename); ?></span></td>
                    <td>
                        <div class="webpresser-file-size">
                            <span class="file-size-value"><?php echo round($original_size / 1024 / 1024, 1); ?> MB</span>
                        </div>
                    </td>
                    <td>
                        <?php if ($is_converted): ?>
                            <span class="webpresser-status-converted" style="font-size: 11px;">✓ Converted</span>
                        <?php else: ?>
                            <span class="webpresser-status-not-converted" style="font-size: 11px;">✗ Not Converted</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($converted_quality !== null): ?>
                            <span style="color: <?php echo $converted_quality == $current_setting ? '#00a32a' : '#d63638'; ?>;">
                                <?php echo $converted_quality; ?>%
                            </span>
                        <?php else: ?>
                            <span style="color: #ccc; font-size: 16px;">⚙️</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button type="button" 
                                class="webpresser-convert-btn" 
                                data-attachment-id="<?php echo $attachment->ID; ?>"
                                onclick="convertSingleImage(<?php echo $attachment->ID; ?>, this)">
                            <?php echo $is_converted ? '🔄 Reconvert' : '⚡ Convert'; ?>
                        </button>
                        <?php if ($is_converted): ?>
                            <button type="button" 
                                    class="webpresser-delete-btn" 
                                    data-attachment-id="<?php echo $attachment->ID; ?>"
                                    onclick="deleteSingleImage(<?php echo $attachment->ID; ?>, this)">
                                🗑️ Delete
                            </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="webpresser-pagination">
                <?php
                $current_url = add_query_arg(array(
                    'page' => 'webpresser',
                    'vizely_search' => $search
                ), admin_url('admin.php'));
                
                // Previous page
                if ($paged > 1): ?>
                    <a href="<?php echo add_query_arg('vizely_page', $paged - 1, $current_url); ?>" class="page-numbers">« Previous</a>
                <?php endif; ?>
                
                <?php
                // Page numbers
                $start_page = max(1, $paged - 2);
                $end_page = min($total_pages, $paged + 2);
                
                for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="<?php echo add_query_arg('vizely_page', $i, $current_url); ?>" 
                       class="page-numbers <?php echo $i === $paged ? 'current' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php
                // Next page
                if ($paged < $total_pages): ?>
                    <a href="<?php echo add_query_arg('vizely_page', $paged + 1, $current_url); ?>" class="page-numbers">Next »</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <script>
        jQuery(document).ready(function($) {
            let progressInterval;
            const generateBtn = $('#generate-webp');
            const deleteBtn = $('#wipe-webp');
            const progressContainer = $('#bulk-operation-progress');
            const progressBar = $('#progress-bar');
            const progressText = $('#progress-text');

            function pollProgress(token, jobType) {
                progressInterval = setInterval(function() {
                    $.post(webpresser_ajax.ajax_url, {
                        action: 'vizely_get_bulk_progress',
                        nonce: webpresser_ajax.nonce,
                        token: token
                    })
                    .done(function(response) {
                        if (response.success) {
                            const data = response.data.progress;
                            
                            // Check for quota exceeded error
                            if (data.error === 'quota_exceeded') {
                                clearInterval(progressInterval);
                                progressText.text('❌ Quota exceeded! Please upgrade your plan to continue converting images.');
                                progressBar.css('width', '100%').css('background-color', '#d63638');
                                generateBtn.prop('disabled', false);
                                deleteBtn.prop('disabled', false);
                                return;
                            }
                            
                            const percentage = (data.processed / data.total) * 100;
                            progressBar.css('width', percentage + '%');
                            
                            let actionText = jobType === 'convert' ? 'Converted' : 'Deleted';
                            progressText.text(`${actionText} ${data.processed} / ${data.total}. Success: ${data.success}, Failed: ${data.failed}.`);

                            if (response.data.finished) {
                                clearInterval(progressInterval);
                                progressText.text(jobType === 'convert' ? 'Conversion complete!' : 'Deletion complete!');
                                generateBtn.prop('disabled', false);
                                deleteBtn.prop('disabled', false);
                            }
                        } else {
                            clearInterval(progressInterval);
                            progressText.text('Error: ' + response.data);
                            generateBtn.prop('disabled', false);
                            deleteBtn.prop('disabled', false);
                        }
                    })
                    .fail(function() {
                        clearInterval(progressInterval);
                        progressText.text('An error occurred while polling for progress.');
                        generateBtn.prop('disabled', false);
                        deleteBtn.prop('disabled', false);
                    });
                }, 2000);
            }

            function startConvertJob() {
                generateBtn.prop('disabled', true);
                deleteBtn.prop('disabled', true);
                progressContainer.show();
                progressText.text('Starting conversion...');

                $.post(webpresser_ajax.ajax_url, {
                    action: 'vizely_mass_convert',
                    nonce: webpresser_ajax.nonce,
                    overwrite: $('#overwrite-existing').is(':checked') ? '1' : '0'
                })
                .done(function(response) {
                    if (response.success) {
                        pollProgress(response.data.token, 'convert');
                    } else {
                        progressText.text('Error: ' + response.data);
                        generateBtn.prop('disabled', false);
                        deleteBtn.prop('disabled', false);
                    }
                })
                .fail(function() {
                    progressText.text('An unknown error occurred.');
                    generateBtn.prop('disabled', false);
                    deleteBtn.prop('disabled', false);
                });
            }

            function startDeleteJob() {
                generateBtn.prop('disabled', true);
                deleteBtn.prop('disabled', true);
                progressContainer.show();
                progressText.text('Starting deletion...');

                $.post(webpresser_ajax.ajax_url, {
                    action: 'vizely_mass_delete',
                    nonce: webpresser_ajax.nonce,
                })
                .done(function(response) {
                    if (response.success) {
                        pollProgress(response.data.token, 'delete');
                    } else {
                        progressText.text('Error: ' + response.data);
                        generateBtn.prop('disabled', false);
                        deleteBtn.prop('disabled', false);
                    }
                })
                .fail(function() {
                    progressText.text('An unknown error occurred.');
                    generateBtn.prop('disabled', false);
                    deleteBtn.prop('disabled', false);
                });
            }

            generateBtn.on('click', startConvertJob);

            deleteBtn.on('click', function() {
                if (confirm('Are you sure you want to delete all WebP files generated by this plugin? This cannot be undone.')) {
                    startDeleteJob();
                }
            });

            // Check for active job on page load
            if (typeof webpresser_active_job !== 'undefined' && webpresser_active_job.token) {
                const token = webpresser_active_job.token;
                const jobType = token.startsWith('convert_') ? 'convert' : 'delete';
                
                generateBtn.prop('disabled', true);
                deleteBtn.prop('disabled', true);
                progressContainer.show();
                progressText.text('Resuming active job...');
                pollProgress(token, jobType);
            }

            // Table-specific functionality
            const convertAllBtn = $('#webpresser-convert-all');
            const selectAllBtn = $('#webpresser-select-all');
            const convertSelectedBtn = $('#webpresser-convert-selected');
            const selectAllCheckbox = $('#webpresser-select-all-checkbox');
            const imageCheckboxes = $('.webpresser-image-checkbox');
            const selectedCountSpan = $('#webpresser-selected-count');

            // Select all functionality
            selectAllCheckbox.on('change', function() {
                const isChecked = $(this).is(':checked');
                imageCheckboxes.prop('checked', isChecked);
                updateSelectedCount();
                updateConvertSelectedButton();
            });

            // Individual checkbox change
            imageCheckboxes.on('change', function() {
                updateSelectedCount();
                updateConvertSelectedButton();
                
                // Update select all checkbox
                const totalCheckboxes = imageCheckboxes.length;
                const checkedCheckboxes = imageCheckboxes.filter(':checked').length;
                selectAllCheckbox.prop('checked', checkedCheckboxes === totalCheckboxes);
            });

            // Select All button functionality
            selectAllBtn.on('click', function() {
                const visibleCheckboxes = $('.webpresser-conversion-table tbody tr:visible .webpresser-image-checkbox');
                const allVisibleChecked = visibleCheckboxes.filter(':checked').length === visibleCheckboxes.length;
                
                if (allVisibleChecked) {
                    // Uncheck all visible
                    visibleCheckboxes.prop('checked', false);
                    selectAllCheckbox.prop('checked', false);
                } else {
                    // Check all visible
                    visibleCheckboxes.prop('checked', true);
                    if (visibleCheckboxes.length === imageCheckboxes.length) {
                        selectAllCheckbox.prop('checked', true);
                    }
                }
                
                updateSelectedCount();
                updateConvertSelectedButton();
            });

            function updateSelectedCount() {
                const selectedCount = imageCheckboxes.filter(':checked').length;
                if (selectedCount > 0) {
                    selectedCountSpan.text(`(${selectedCount} selected)`);
                } else {
                    selectedCountSpan.text('');
                }
            }

            function updateConvertSelectedButton() {
                const selectedCount = imageCheckboxes.filter(':checked').length;
                if (selectedCount > 0) {
                    convertSelectedBtn.show();
                } else {
                    convertSelectedBtn.hide();
                }
            }

            // Convert all images in table
            convertAllBtn.on('click', function() {
                if (confirm('Are you sure you want to convert all images in this table? This may take some time.')) {
                    const attachmentIds = [];
                    imageCheckboxes.each(function() {
                        attachmentIds.push($(this).val());
                    });
                    
                    if (attachmentIds.length === 0) {
                        alert('No images found to convert.');
                        return;
                    }
                    
                    convertMultipleImages(attachmentIds, 'all');
                }
            });

            // Convert selected images
            convertSelectedBtn.on('click', function() {
                const selectedIds = [];
                imageCheckboxes.filter(':checked').each(function() {
                    selectedIds.push($(this).val());
                });
                
                if (selectedIds.length === 0) {
                    alert('Please select at least one image to convert.');
                    return;
                }
                
                convertMultipleImages(selectedIds, 'selected');
            });

            function convertMultipleImages(attachmentIds, type) {
                const button = type === 'all' ? convertAllBtn : convertSelectedBtn;
                const originalText = button.text();
                
                button.prop('disabled', true).text('Converting...');
                
                $.post(ajaxurl, {
                    action: 'vizely_convert_multiple',
                    attachment_ids: attachmentIds,
                    nonce: '<?php echo wp_create_nonce('vizely_nonce'); ?>'
                })
                .done(function(response) {
                    if (response.success) {
                        // Show success message
                        const successDiv = document.createElement('div');
                        successDiv.style.cssText = 'position:fixed;top:32px;right:20px;background:#00a32a;color:white;padding:10px 15px;border-radius:4px;z-index:999999;font-weight:bold;';
                        successDiv.textContent = `✓ ${response.data.converted} images converted successfully`;
                        document.body.appendChild(successDiv);
                        
                        setTimeout(() => {
                            if (document.body.contains(successDiv)) {
                                document.body.removeChild(successDiv);
                            }
                        }, 3000);
                        
                        // Refresh the table after a short delay
                        setTimeout(() => {
                            location.reload();
                        }, 1000);
                    } else {
                        alert('Conversion failed: ' + (response.data || 'Unknown error'));
                    }
                })
                .fail(function() {
                    alert('Conversion failed: Network error');
                })
                .always(function() {
                    button.prop('disabled', false).text(originalText);
                });
            }

            // Auto-refresh table after bulk operations complete
            function refreshTableAfterBulkOperation() {
                setTimeout(() => {
                    location.reload();
                }, 2000);
            }

            // Override the existing pollProgress function to refresh table
            const originalPollProgress = pollProgress;
            pollProgress = function(token, jobType) {
                originalPollProgress(token, jobType);
                
                // Add table refresh when bulk operations complete
                const originalInterval = progressInterval;
                progressInterval = setInterval(function() {
                    $.post(webpresser_ajax.ajax_url, {
                        action: 'vizely_get_bulk_progress',
                        nonce: webpresser_ajax.nonce,
                        token: token
                    })
                    .done(function(response) {
                        if (response.success && response.data.finished) {
                            // Refresh table after bulk operation completes
                            setTimeout(() => {
                                location.reload();
                            }, 2000);
                        }
                    });
                }, 2000);
            };

            // Search functionality
            const searchInput = $('#webpresser-search-input');
            const clearSearchBtn = $('#webpresser-clear-search');

            searchInput.on('input', function() {
                const searchTerm = $(this).val().toLowerCase();
                const tableRows = $('.webpresser-conversion-table tbody tr');
                
                if (searchTerm.length > 0) {
                    clearSearchBtn.show();
                    
                    tableRows.each(function() {
                        const filename = $(this).find('.webpresser-filename').text().toLowerCase();
                        if (filename.includes(searchTerm)) {
                            $(this).show();
                        } else {
                            $(this).hide();
                        }
                    });
                } else {
                    clearSearchBtn.hide();
                    tableRows.show();
                }
                
                // Update checkbox functionality for visible rows
                updateSelectAllCheckbox();
            });

            clearSearchBtn.on('click', function() {
                searchInput.val('');
                $('.webpresser-conversion-table tbody tr').show();
                $(this).hide();
                updateSelectAllCheckbox();
            });

            function updateSelectAllCheckbox() {
                const visibleCheckboxes = $('.webpresser-conversion-table tbody tr:visible .webpresser-image-checkbox');
                const checkedVisibleCheckboxes = visibleCheckboxes.filter(':checked');
                
                if (checkedVisibleCheckboxes.length === 0) {
                    selectAllCheckbox.prop('checked', false);
                } else if (checkedVisibleCheckboxes.length === visibleCheckboxes.length) {
                    selectAllCheckbox.prop('checked', true);
                } else {
                    selectAllCheckbox.prop('indeterminate', true);
                }
                
                updateSelectedCount();
                updateConvertSelectedButton();
            }
        });

        function convertSingleImage(attachmentId, button) {
            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Converting...';
            
            jQuery.post(ajaxurl, {
                action: 'vizely_convert_single',
                attachment_id: attachmentId,
                nonce: '<?php echo wp_create_nonce('vizely_nonce'); ?>'
            })
            .done(function(data) {
                if (data.success) {
                    // Update status
                    const row = button.closest('tr');
                    const statusCell = row.cells[3]; // Status is now in 4th column
                    statusCell.innerHTML = '<span class="webpresser-status-converted">✓ Converted</span>';
                    
                    // Update quality cell 
                    const qualityCell = row.cells[4]; // Quality is now in 5th column
                    const currentQuality = <?php echo get_option('vizely_quality', '80'); ?>;
                    qualityCell.innerHTML = '<span style="color: #00a32a;">' + currentQuality + '%</span>';
                    
                    button.textContent = '🔄 Reconvert';
                    
                    // Add delete button if it doesn't exist
                    const actionCell = row.cells[5]; // Action is now in 6th column
                    if (!actionCell.querySelector('.webpresser-delete-btn')) {
                        const deleteBtn = document.createElement('button');
                        deleteBtn.type = 'button';
                        deleteBtn.className = 'vizely-delete-btn';
                        deleteBtn.setAttribute('data-attachment-id', attachmentId);
                        deleteBtn.setAttribute('onclick', 'deleteSingleImage(' + attachmentId + ', this)');
                        deleteBtn.textContent = '🗑️ Delete';
                        actionCell.appendChild(deleteBtn);
                    }
                    
                    // Show success message
                    const successDiv = document.createElement('div');
                    successDiv.style.cssText = 'position:fixed;top:32px;right:20px;background:#00a32a;color:white;padding:10px 15px;border-radius:4px;z-index:999999;font-weight:bold;';
                    successDiv.textContent = '✓ Image converted successfully';
                    document.body.appendChild(successDiv);
                    
                    setTimeout(() => {
                        if (document.body.contains(successDiv)) {
                            document.body.removeChild(successDiv);
                        }
                    }, 3000);
                } else {
                    alert('Conversion failed: ' + (data.data || 'Unknown error'));
                    button.textContent = originalText;
                }
                button.disabled = false;
            })
            .fail(function() {
                alert('Conversion failed: Network error');
                button.textContent = originalText;
                button.disabled = false;
            });
        }
        
        function deleteSingleImage(attachmentId, button) {
            if (!confirm('Are you sure you want to delete the WebP file for this image?')) {
                return;
            }
            
            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Deleting...';
            
            jQuery.post(ajaxurl, {
                action: 'vizely_delete_single',
                attachment_id: attachmentId,
                nonce: '<?php echo wp_create_nonce('vizely_nonce'); ?>'
            })
            .done(function(data) {
                if (data.success) {
                    // Update status
                    const row = button.closest('tr');
                    const statusCell = row.cells[3]; // Status is now in 4th column
                    statusCell.innerHTML = '<span class="webpresser-status-not-converted">✗ Not Converted</span>';
                    
                    // Update quality cell
                    const qualityCell = row.cells[4]; // Quality is now in 5th column
                    qualityCell.innerHTML = '<span style="color: #ccc; font-size: 16px;">⚙️</span>';
                    
                    // Update file size cell
                    const fileSizeCell = row.cells[2]; // File size is now in 3rd column
                    const originalSize = fileSizeCell.querySelector('.file-size-value').textContent;
                    fileSizeCell.innerHTML = '<div class="webpresser-file-size"><span class="file-size-value">' + originalSize + '</span></div>';
                    
                    // Remove delete button and change convert button
                    const actionCell = row.cells[5]; // Action is now in 6th column
                    const convertBtn = actionCell.querySelector('.webpresser-convert-btn');
                    convertBtn.textContent = '⚡ Convert';
                    button.remove();
                    
                    // Show success message
                    const successDiv = document.createElement('div');
                    successDiv.style.cssText = 'position:fixed;top:32px;right:20px;background:#00a32a;color:white;padding:10px 15px;border-radius:4px;z-index:999999;font-weight:bold;';
                    successDiv.textContent = '✓ WebP file deleted successfully';
                    document.body.appendChild(successDiv);
                    
                    setTimeout(() => {
                        if (document.body.contains(successDiv)) {
                            document.body.removeChild(successDiv);
                        }
                    }, 3000);
                } else {
                    alert('Deletion failed: ' + (data.data || 'Unknown error'));
                    button.textContent = originalText;
                }
                button.disabled = false;
            })
            .fail(function() {
                alert('Deletion failed: Network error');
                button.textContent = originalText;
                button.disabled = false;
            });
        }
        </script>
        
        <?php
    }
    
    
    private function get_user_info() {
        global $webpresser_instance;
        
        if (!$webpresser_instance) {
            $webpresser_instance = new Vizely();
        }
        
        $jwt_token = $webpresser_instance->get_current_token();
        
        if (!$jwt_token) {
            return array(
                'plan' => array('name' => 'Basic'),
                'usage' => array('current' => 0)
            );
        }
        
        // Get user info with plan data from unified endpoint
        $user_response = wp_remote_get(VIZELY_API_URL . '/api/user/me', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $jwt_token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 15
        ));
        
        if (is_wp_error($user_response) || wp_remote_retrieve_response_code($user_response) !== 200) {
            return array(
                'plan' => array('name' => 'Basic'),
                'usage' => array('current' => 0)
            );
        }
        
        $user_data = json_decode(wp_remote_retrieve_body($user_response), true);
        
        if (!$user_data) {
            return array(
                'plan' => array('name' => 'Basic'),
                'usage' => array('current' => 0)
            );
        }
        
        // Build result from user data
        $result = array(
            'plan' => array('name' => 'Basic'),
            'usage' => array('current' => 0)
        );
        
        // Parse plan data from unified response
        if (isset($user_data['plan'])) {
            $plan_info = $user_data['plan'];
            if (isset($plan_info['name'])) {
                $result['plan']['name'] = $plan_info['name'];
            }
            if (isset($plan_info['quota'])) {
                $result['plan']['quota'] = $plan_info['quota'];
            }
        }
        
        // Parse usage data from unified response
        if (isset($user_data['current_usage'])) {
            $result['usage']['current'] = $user_data['current_usage'];
        }
        
        // Store the day for daily quota tracking
        if (isset($user_data['last_reset_date'])) {
            $result['usage']['day'] = $user_data['last_reset_date'];
        }
        
        return $result;
    }
    
    public function existing_email_field_callback() {
        $existing_email = get_option('vizely_existing_email', '');
        echo '<input type="email" name="vizely_existing_email" value="' . esc_attr($existing_email) . '" class="regular-text" />';
        echo '<p class="description">Enter your existing WebPresser account email</p>';
    }
    
    public function existing_password_field_callback() {
        $existing_password = get_option('vizely_existing_password', '');
        echo '<input type="password" name="vizely_existing_password" value="' . esc_attr($existing_password) . '" class="regular-text" />';
        echo '<p class="description">Enter your existing WebPresser account password</p>';
    }
    
    public function connect_existing_field_callback() {
        echo '<button type="button" id="connect-existing-account" class="button button-secondary">Connect Existing Account</button>';
        echo '<p class="description">Click to connect your existing WebPresser account</p>';
        echo '<div id="connect-existing-result" style="margin-top: 10px;"></div>';
        
        // Add JavaScript for connecting existing account
        ?>
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            $('#connect-existing-account').on('click', function() {
                var email = $('input[name="vizely_existing_email"]').val();
                var password = $('input[name="vizely_existing_password"]').val();
                var button = $(this);
                var resultDiv = $('#connect-existing-result');
                
                if (!email || !password) {
                    resultDiv.html('<div class="notice notice-error"><p>Please enter both email and password.</p></div>');
                    return;
                }
                
                button.prop('disabled', true).text('Connecting...');
                resultDiv.html('');
                
                $.post(ajaxurl, {
                    action: 'vizely_connect_existing',
                    email: email,
                    password: password,
                    nonce: '<?php echo wp_create_nonce('vizely_nonce'); ?>'
                })
                .done(function(data) {
                    if (data.success) {
                        resultDiv.html('<div class="notice notice-success"><p>Successfully connected! Refreshing page...</p></div>');
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        resultDiv.html('<div class="notice notice-error"><p>Connection failed: ' + (data.data || 'Unknown error') + '</p></div>');
                    }
                })
                .fail(function() {
                    resultDiv.html('<div class="notice notice-error"><p>Network error. Please try again.</p></div>');
                })
                .always(function() {
                    button.prop('disabled', false).text('Connect Existing Account');
                });
            });
        });
        
        // Auto-filter search functionality
        jQuery(document).ready(function($) {
            const searchInput = $('#webpresser-search-input');
            const clearBtn = $('#webpresser-clear-search');
            let searchTimeout;
            
            // Show clear button if there's initial search value
            if (searchInput.val().trim()) {
                clearBtn.show();
            }
            
            // Auto-filter on input
            searchInput.on('input', function() {
                const searchTerm = $(this).val().toLowerCase().trim();
                const tableRows = $('.webpresser-conversion-table tbody tr');
                
                // Show/hide clear button
                if (searchTerm) {
                    clearBtn.show();
                } else {
                    clearBtn.hide();
                }
                
                // Filter table rows
                tableRows.each(function() {
                    const filename = $(this).find('.webpresser-filename').text().toLowerCase();
                    if (filename.includes(searchTerm)) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });
                
                // Update URL without page reload
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(function() {
                    const currentUrl = new URL(window.location);
                    if (searchTerm) {
                        currentUrl.searchParams.set('vizely_search', searchTerm);
                    } else {
                        currentUrl.searchParams.delete('vizely_search');
                    }
                    currentUrl.searchParams.delete('vizely_page'); // Reset to first page
                    window.history.replaceState({}, '', currentUrl);
                }, 500);
            });
            
            // Clear search
            clearBtn.on('click', function() {
                searchInput.val('');
                $('.webpresser-conversion-table tbody tr').show();
                clearBtn.hide();
                
                // Update URL
                const currentUrl = new URL(window.location);
                currentUrl.searchParams.delete('vizely_search');
                currentUrl.searchParams.delete('vizely_page');
                window.history.replaceState({}, '', currentUrl);
            });
        });
        </script>
        <?php
    }

    public function render_audit_dashboard() {
        ?>
        <div class="webpresser-admin">
            <div class="webpresser-header">
                <h1>WebPresser</h1>
                <p class="webpresser-tagline">Local Image Audit</p>
            </div>

            <div class="webpresser-card">
                <h2>Connect to Unlock Full Power</h2>
                <p>You're using WebPresser in offline mode. Connect your site to get access to our powerful image optimization cloud service.</p>
                <a href="<?php echo admin_url('admin.php?page=webpresser-setup'); ?>" class="button button-primary">Connect Now</a>
            </div>

            <div class="webpresser-card">
                <h2>Media Library Audit</h2>
                <p>Scan your library to see how many images can be optimized.</p>
                <button class="button" id="webpresser-scan-library">Scan Media Library</button>
                <div id="webpresser-audit-results" style="display:none; margin-top: 20px;">
                    <!-- Results will be loaded here -->
                </div>
            </div>
        </div>
        <?php
    }

    public function setup_page() {
        ?>
        <div class="webpresser-admin-setup">
            <div class="webpresser-setup-card">
                <h1>Welcome to WebPresser!</h1>
                <p>Connect your site to our service to start optimizing your images and speed up your website.</p>
                
                <div class="webpresser-setup-actions">
                    <a href="#" class="button button-primary button-hero" id="webpresser-connect-account">Create Free Account & Connect</a>
                    <a href="<?php echo admin_url('admin.php?page=webpresser&webpresser_setup_skipped=1'); ?>" class="button button-secondary button-hero" id="webpresser-skip-setup">Skip for Now</a>
                </div>

                <p class="description">By clicking "Create Free Account", an account will be created on webpresser.com using your administrator email address. Please review our Terms of Service and Privacy Policy.</p>
                
                <hr style="margin: 30px 0;">
                
                <h3>Already have an account?</h3>
                <p>If you already have a WebPresser account, you can connect it here:</p>
                
                <div class="webpresser-existing-account-form">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">
                                <label for="webpresser-existing-email">Email Address</label>
                            </th>
                            <td>
                                <input type="email" id="webpresser-existing-email" name="vizely_existing_email" class="regular-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="webpresser-existing-password">Password</label>
                            </th>
                            <td>
                                <input type="password" id="webpresser-existing-password" name="vizely_existing_password" class="regular-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"></th>
                            <td>
                                <button type="button" id="webpresser-connect-existing" class="button button-secondary">Connect Existing Account</button>
                                <div id="webpresser-connect-existing-result" style="margin-top: 10px;"></div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        <style>
            .webpresser-admin-setup {
                display: flex;
                justify-content: center;
                align-items: center;
                height: 100vh;
                background-color: #f0f0f1;
            }
            .webpresser-setup-card {
                background: #fff;
                padding: 40px;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.1);
                text-align: center;
                max-width: 500px;
                width: 100%;
            }
            .webpresser-setup-actions {
                margin: 30px 0;
                display: flex;
                gap: 15px;
                justify-content: center;
            }
            .webpresser-existing-account-form {
                text-align: left;
                margin-top: 20px;
            }
            .webpresser-existing-account-form .form-table {
                margin: 0;
            }
            .webpresser-existing-account-form .form-table th {
                padding: 8px 10px 8px 0;
                width: 120px;
                font-weight: 600;
            }
            .webpresser-existing-account-form .form-table td {
                padding: 8px 10px;
            }
        </style>
        
        <script>
        jQuery(document).ready(function($) {
            $('#webpresser-connect-account').on('click', function(e) {
                e.preventDefault();
                var button = $(this);
                
                button.prop('disabled', true).text('Connecting...');

                $.post(webpresser_ajax.ajax_url, {
                    action: 'vizely_auto_setup',
                    nonce: webpresser_ajax.nonce
                })
                .done(function(response) {
                    if (response.success) {
                        window.location.href = webpresser_ajax.admin_url;
                    } else {
                        alert('Connection failed: ' + response.data);
                        button.prop('disabled', false).text('Create Free Account & Connect');
                    }
                })
                .fail(function(xhr, status, error) {
                    alert('An error occurred during connection.');
                    button.prop('disabled', false).text('Create Free Account & Connect');
                });
            });
            
            // Existing account connection
            $('#webpresser-connect-existing').on('click', function() {
                var email = $('#webpresser-existing-email').val();
                var password = $('#webpresser-existing-password').val();
                var button = $(this);
                var resultDiv = $('#webpresser-connect-existing-result');
                
                if (!email || !password) {
                    resultDiv.html('<div class="notice notice-error"><p>Please enter both email and password.</p></div>');
                    return;
                }
                
                button.prop('disabled', true).text('Connecting...');
                resultDiv.html('');
                
                $.post(webpresser_ajax.ajax_url, {
                    action: 'vizely_connect_existing',
                    email: email,
                    password: password,
                    nonce: webpresser_ajax.nonce
                })
                .done(function(data) {
                    if (data.success) {
                        resultDiv.html('<div class="notice notice-success"><p>Successfully connected! Redirecting...</p></div>');
                        setTimeout(function() {
                            window.location.href = webpresser_ajax.admin_url;
                        }, 2000);
                    } else {
                        resultDiv.html('<div class="notice notice-error"><p>Connection failed: ' + (data.data || 'Unknown error') + '</p></div>');
                    }
                })
                .fail(function() {
                    resultDiv.html('<div class="notice notice-error"><p>Network error. Please try again.</p></div>');
                })
                .always(function() {
                    button.prop('disabled', false).text('Connect Existing Account');
                });
            });
        });
        </script>
        <?php
    }
}

new WebPresser_Admin();