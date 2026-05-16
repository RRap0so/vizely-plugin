<?php

namespace Vizely\Job;

if (!defined('MINUTE_IN_SECONDS')) {
    define('MINUTE_IN_SECONDS', 60);
}

class JobManager {
    private $vizely;

    public function __construct($vizely) {
        $this->vizely = $webpresser;
        add_action('vizely_convert_image', [$this, 'process_conversion_job'], 10, 2);
        add_action('vizely_delete_image', [$this, 'process_deletion_job'], 10, 1);
        add_action('vizely_bulk_delete_images', [$this, 'process_bulk_deletion_job'], 10, 1);
        add_action('vizely_bulk_convert_images', [$this, 'process_bulk_conversion_job'], 10, 1);
    }



    public function process_conversion_job($attachment_id, $overwrite) {
        if ($this->is_job_running()) {
            $args = ['attachment_id' => $attachment_id, 'overwrite' => $overwrite];
            as_schedule_single_action(time() + (2 * MINUTE_IN_SECONDS), 'vizely_convert_image', $args, 'vizely-conversions');
            return;
        }

        $this->set_job_running(true);

        try {
            $result = $this->vizely->convert_single_image($attachment_id);
            
            if (!$result['success']) {
                as_schedule_single_action(time() + (5 * MINUTE_IN_SECONDS), 'vizely_convert_image', ['attachment_id' => $attachment_id, 'overwrite' => $overwrite], 'vizely-conversions');
            }

            return $result;
        } finally {
            $this->set_job_running(false);
        }
    }

    public function process_deletion_job($webp_path) {
        if ($this->is_job_running()) {
            as_schedule_single_action(time() + (2 * MINUTE_IN_SECONDS), 'vizely_delete_image', ['webp_path' => $webp_path], 'vizely-deletions');
            return;
        }

        $this->set_job_running(true);

        try {
            $this->vizely->delete_single_webp_file($webp_path);
        } finally {
            $this->set_job_running(false);
        }
    }

    public function process_bulk_deletion_job($webp_paths) {
        if ($this->is_job_running()) {
            as_schedule_single_action(time() + (2 * MINUTE_IN_SECONDS), 'vizely_bulk_delete_images', ['webp_paths' => $webp_paths], 'vizely-deletions');
            return;
        }

        $this->set_job_running(true);

        try {
            $deleted_count = 0;
            $failed_count = 0;
            $batch_size = 10; // Process 10 files at a time
            $processed_count = 0;
            
            foreach ($webp_paths as $webp_path) {
                try {
                    $this->vizely->delete_single_webp_file($webp_path);
                    $deleted_count++;
                    $processed_count++;
                    
                    // If we've processed a batch, take a small break to avoid overwhelming the system
                    if ($processed_count % $batch_size === 0) {
                        sleep(1); // Small delay between batches
                    }
                    
                } catch (Exception $e) {
                    $failed_count++;
                    $processed_count++;
                }
            }
            
            return array(
                'success' => true,
                'deleted_count' => $deleted_count,
                'failed_count' => $failed_count,
                'total_processed' => count($webp_paths)
            );
        } finally {
            $this->set_job_running(false);
        }
    }

    public function process_bulk_conversion_job($attachments_data) {
        if ($this->is_job_running()) {
            as_schedule_single_action(time() + (2 * MINUTE_IN_SECONDS), 'vizely_bulk_convert_images', ['attachments' => $attachments_data], 'vizely-conversions');
            return;
        }

        $this->set_job_running(true);

        try {
            $converted_count = 0;
            $failed_count = 0;
            $batch_size = 5; // Process 5 images at a time
            $processed_count = 0;
            
            foreach ($attachments_data as $attachment_data) {
                try {
                    $attachment_id = $attachment_data['attachment_id'];
                    $overwrite = $attachment_data['overwrite'];
                    
                    // Convert the single image
                    $result = $this->vizely->convert_single_image($attachment_id);
                    
                    if ($result['success']) {
                        $converted_count++;
                    } else {
                        $failed_count++;
                    }
                    
                    $processed_count++;
                    
                    // If we've processed a batch, take a small break to avoid overwhelming the system
                    if ($processed_count % $batch_size === 0) {
                        sleep(1); // Small delay between batches
                    }
                    
                } catch (Exception $e) {
                    $failed_count++;
                    $processed_count++;
                }
            }
            
            return array(
                'success' => true,
                'converted_count' => $converted_count,
                'failed_count' => $failed_count,
                'total_processed' => count($attachments_data)
            );
        } finally {
            $this->set_job_running(false);
        }
    }



    private function is_job_running() {
        // A transient-based lock is more robust as it can expire.
        return get_transient('vizely_job_lock') !== false;
    }

    private function set_job_running($is_running) {
        if ($is_running) {
            // Set a lock that expires in 5 minutes, in case a job fails catastrophically.
            set_transient('vizely_job_lock', true, 5 * MINUTE_IN_SECONDS);
        } else {
            delete_transient('vizely_job_lock');
        }
    }

    public function has_pending_jobs() {
        // Check if there are any pending jobs in the Action Scheduler queue
        
        // Check for pending conversion jobs
        $pending_conversions = as_get_scheduled_actions([
            'hook' => 'vizely_bulk_convert_images',
            'status' => 'pending',
            'per_page' => 1
        ]);

        // Check for pending deletion jobs
        $pending_deletions = as_get_scheduled_actions([
            'hook' => 'vizely_bulk_delete_images',
            'status' => 'pending',
            'per_page' => 1
        ]);

        // Check for any running jobs
        $running_jobs = as_get_scheduled_actions([
            'hook' => ['vizely_bulk_convert_images', 'vizely_bulk_delete_images'],
            'status' => 'in-progress',
            'per_page' => 1
        ]);

        return !empty($pending_conversions) || !empty($pending_deletions) || !empty($running_jobs) || $this->is_job_running();
    }
} 