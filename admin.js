jQuery(document).ready(function($) {
    $('#webpresser-scan-library').on('click', function() {
        var button = $(this);
        var resultsDiv = $('#webpresser-audit-results');

        button.prop('disabled', true).text('Scanning...');
        resultsDiv.hide();

        $.post(ajaxurl, {
            action: 'webpresser_scan_library',
            nonce: webpresser_ajax.nonce
        })
        .done(function(response) {
            if (response.success) {
                var data = response.data;
                var optimizationPercentage = data.total_images > 0 ? Math.round((data.unoptimized_images / data.total_images) * 100) : 0;
                var savingsPercentage = data.total_size_mb > 0 ? Math.round((data.potential_savings_mb / data.total_size_mb) * 100) : 0;
                
                // Calculate savings for different quality settings
                var savings80 = data.total_size_mb * 0.75; // 75% of original size for 80 quality
                var savings90 = data.total_size_mb * 0.85; // 85% of original size for 90 quality
                var savings100 = data.total_size_mb * 0.95; // 95% of original size for 100 quality
                
                var html = '<div class="webpresser-audit-results">';
                
                // Header with summary
                html += '<div class="webpresser-audit-header">';
                html += '<h3>Media Library Analysis</h3>';
                html += '<p class="webpresser-audit-subtitle">Optimization opportunities found in your media library</p>';
                html += '</div>';
                
                // Main metrics with progress bars
                html += '<div class="webpresser-audit-metrics">';
                
                // Optimization Status
                html += '<div class="webpresser-metric-item">';
                html += '<div class="webpresser-metric-header">';
                html += '<span class="webpresser-metric-label">Optimization Status</span>';
                html += '<span class="webpresser-metric-value">' + data.unoptimized_images + ' of ' + data.total_images + ' images</span>';
                html += '</div>';
                html += '<div class="webpresser-progress-bar">';
                html += '<div class="webpresser-progress-fill" style="width: ' + optimizationPercentage + '%; background-color: #dc3545;"></div>';
                html += '</div>';
                html += '<div class="webpresser-metric-footer">';
                html += '<span class="webpresser-metric-percentage">' + optimizationPercentage + '% need optimization</span>';
                html += '</div>';
                html += '</div>';
                
                // Size Analysis with detailed quality options
                html += '<div class="webpresser-metric-item">';
                html += '<div class="webpresser-metric-header">';
                html += '<span class="webpresser-metric-label">Size Analysis</span>';
                html += '<span class="webpresser-metric-value">' + data.total_size_mb + ' MB total</span>';
                html += '</div>';
                html += '<div class="webpresser-progress-bar">';
                html += '<div class="webpresser-progress-fill" style="width: ' + savingsPercentage + '%; background-color: #28a745;"></div>';
                html += '</div>';
                html += '<div class="webpresser-metric-footer">';
                html += '<span class="webpresser-metric-percentage">' + data.potential_savings_mb + ' MB potential savings (' + savingsPercentage + '%)</span>';
                html += '</div>';
                
                // Detailed quality breakdown
                html += '<div class="webpresser-quality-breakdown">';
                html += '<div class="webpresser-quality-item">';
                html += '<span class="webpresser-quality-label">WebP 80 Quality:</span>';
                html += '<span class="webpresser-quality-savings">' + (data.total_size_mb - savings80).toFixed(2) + ' MB savings</span>';
                html += '</div>';
                html += '<div class="webpresser-quality-item">';
                html += '<span class="webpresser-quality-label">WebP 90 Quality:</span>';
                html += '<span class="webpresser-quality-savings">' + (data.total_size_mb - savings90).toFixed(2) + ' MB savings</span>';
                html += '</div>';
                html += '<div class="webpresser-quality-item">';
                html += '<span class="webpresser-quality-label">WebP 100 Quality:</span>';
                html += '<span class="webpresser-quality-savings">' + (data.total_size_mb - savings100).toFixed(2) + ' MB savings</span>';
                html += '</div>';
                html += '</div>';
                html += '</div>';
                
                html += '</div>';
                resultsDiv.html(html).show();
            } else {
                resultsDiv.html('<div class="webpresser-error"><p>Error: ' + response.data + '</p></div>').show();
            }
        })
        .fail(function() {
            resultsDiv.html('<div class="webpresser-error"><p>An error occurred during the scan.</p></div>').show();
        })
        .always(function() {
            button.prop('disabled', false).text('Scan Media Library');
        });
    });

    $('#webpresser-connect-account').on('click', function(e) {
        e.preventDefault();
        var button = $(this);
        
        // Prevent multiple clicks
        if (button.prop('disabled')) {
            return;
        }
        
        button.prop('disabled', true).text('Connecting...');

        $.post(ajaxurl, {
            action: 'webpresser_auto_setup',
            nonce: webpresser_ajax.nonce
        })
        .done(function(response) {
            if (response.success) {
                window.location.href = webpresser_ajax.admin_url;
            } else {
                if (response.data && response.data.includes('already in progress')) {
                    alert('Account setup is already in progress. Please wait a moment and try again.');
                } else {
                    alert('Connection failed: ' + response.data);
                }
                button.prop('disabled', false).text('Create Free Account & Connect');
            }
        })
        .fail(function() {
            alert('An error occurred during connection.');
            button.prop('disabled', false).text('Create Free Account & Connect');
        });
    });
}); 