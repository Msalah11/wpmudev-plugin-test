/**
 * Posts Maintenance JavaScript functionality.
 */
(function($) {
    'use strict';

    let scanInProgress = false;
    let progressInterval = null;

    $(document).ready(function() {
        initPostsMaintenance();
    });

    function initPostsMaintenance() {
        // Handle scan form submission
        $('#posts-maintenance-form').on('submit', function(e) {
            e.preventDefault();
            startScan();
        });

        // Handle scan button click
        $('#scan-posts-btn').on('click', function(e) {
            e.preventDefault();
            startScan();
        });

        // Check if there's already a scan in progress
        checkScanProgress();
    }

    function startScan() {
        if (scanInProgress) {
            return;
        }

        const formData = new FormData();
        const postTypes = [];
        
        // Get selected post types
        $('input[name="post_types[]"]:checked').each(function() {
            postTypes.push($(this).val());
        });

        if (postTypes.length === 0) {
            alert(wpmudevPostsMaintenance.strings.scanError + ' Please select at least one post type.');
            return;
        }

        const batchSize = parseInt($('#batch-size').val()) || 50;

        formData.append('action', 'wpmudev_scan_posts');
        formData.append('nonce', wpmudevPostsMaintenance.nonce);
        formData.append('batch_size', batchSize);
        
        postTypes.forEach(function(postType) {
            formData.append('post_types[]', postType);
        });

        // Update UI
        setScanInProgress(true);
        showScanStatus(wpmudevPostsMaintenance.strings.scanning);

        // Start the scan
        $.ajax({
            url: wpmudevPostsMaintenance.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    showScanStatus('Scan started successfully. Processing ' + response.data.total_posts + ' posts...');
                    startProgressMonitoring();
                } else {
                    handleScanError(response.data ? response.data.message : 'Unknown error occurred');
                }
            },
            error: function(xhr, status, error) {
                handleScanError('AJAX error: ' + error);
            }
        });
    }

    function startProgressMonitoring() {
        if (progressInterval) {
            clearInterval(progressInterval);
        }

        progressInterval = setInterval(function() {
            checkScanProgress();
        }, 2000); // Check every 2 seconds
    }

    function checkScanProgress() {
        $.ajax({
            url: wpmudevPostsMaintenance.ajaxUrl,
            type: 'POST',
            data: {
                action: 'wpmudev_get_scan_progress',
                nonce: wpmudevPostsMaintenance.nonce
            },
            success: function(response) {
                if (response.success && response.data) {
                    updateProgressDisplay(response.data);
                    
                    if (response.data.is_complete) {
                        handleScanComplete(response.data);
                    } else {
                        scanInProgress = true;
                        if (!progressInterval) {
                            startProgressMonitoring();
                        }
                    }
                }
            },
            error: function(xhr, status, error) {
                console.error('Error checking scan progress:', error);
            }
        });
    }

    function updateProgressDisplay(progress) {
        // Update or create progress container if it doesn't exist
        if ($('#scan-progress-container').length === 0) {
            createProgressContainer();
        }

        // Update progress information
        $('#scan-status').text(progress.is_complete ? 'Complete' : 'In Progress');
        $('#scan-progress').text(progress.processed_posts);
        $('#scan-total').text(progress.total_posts);

        // Update progress bar
        const percentage = Math.round(progress.percentage * 10) / 10;
        $('.progress-bar-fill').css('width', percentage + '%');
        $('.progress-percentage').text(percentage + '%');

        // Update status message
        if (!progress.is_complete) {
            const statusMessage = wpmudevPostsMaintenance.strings.processingPosts
                .replace('%d', progress.processed_posts)
                .replace('%d', progress.total_posts);
            showScanStatus(statusMessage);
        }

        // Show errors if any
        if (progress.errors && progress.errors.length > 0) {
            displayErrors(progress.errors);
        }
    }

    function createProgressContainer() {
        const progressHtml = `
            <div class="card">
                <h2>Scan Progress</h2>
                <div id="scan-progress-container">
                    <div class="progress-info">
                        <p><strong>Status:</strong> <span id="scan-status">In Progress</span></p>
                        <p><strong>Progress:</strong> <span id="scan-progress">0</span> / <span id="scan-total">0</span></p>
                    </div>
                    <div class="progress-bar-container">
                        <div class="progress-bar">
                            <div class="progress-bar-fill" style="width: 0%"></div>
                        </div>
                        <span class="progress-percentage">0%</span>
                    </div>
                    <div class="scan-status-message"></div>
                    <div class="scan-errors" style="display: none;">
                        <h4>Errors:</h4>
                        <ul class="error-list"></ul>
                    </div>
                </div>
            </div>
        `;
        
        $('.wpmudev-posts-maintenance-container').append(progressHtml);
    }

    function displayErrors(errors) {
        const errorContainer = $('.scan-errors');
        const errorList = $('.error-list');
        
        errorList.empty();
        errors.forEach(function(error) {
            errorList.append('<li>' + escapeHtml(error) + '</li>');
        });
        
        if (errors.length > 0) {
            errorContainer.show();
        }
    }

    function handleScanComplete(progress) {
        setScanInProgress(false);
        
        if (progressInterval) {
            clearInterval(progressInterval);
            progressInterval = null;
        }

        const hasErrors = progress.errors && progress.errors.length > 0;
        const message = hasErrors 
            ? `Scan completed with ${progress.errors.length} errors. Processed ${progress.processed_posts} of ${progress.total_posts} posts.`
            : wpmudevPostsMaintenance.strings.scanComplete + ` Processed ${progress.processed_posts} posts.`;

        showScanStatus(message, hasErrors ? 'warning' : 'success');
    }

    function handleScanError(message) {
        setScanInProgress(false);
        
        if (progressInterval) {
            clearInterval(progressInterval);
            progressInterval = null;
        }

        showScanStatus(wpmudevPostsMaintenance.strings.scanError + ' ' + message, 'error');
    }

    function setScanInProgress(inProgress) {
        scanInProgress = inProgress;
        
        const button = $('#scan-posts-btn');
        const form = $('#posts-maintenance-form');
        
        if (inProgress) {
            button.prop('disabled', true).text('Scanning...');
            form.find('input, select').prop('disabled', true);
        } else {
            button.prop('disabled', false).text('Start Scan');
            form.find('input, select').prop('disabled', false);
        }
    }

    function showScanStatus(message, type = 'info') {
        // Remove existing notices
        $('.scan-notice').remove();
        
        // Create notice element
        let noticeClass = 'notice scan-notice';
        switch (type) {
            case 'success':
                noticeClass += ' notice-success';
                break;
            case 'warning':
                noticeClass += ' notice-warning';
                break;
            case 'error':
                noticeClass += ' notice-error';
                break;
            default:
                noticeClass += ' notice-info';
        }

        const notice = $('<div class="' + noticeClass + '"><p>' + escapeHtml(message) + '</p></div>');
        
        // Insert after the page title
        $('.wrap h1').after(notice);

        // Also update status in progress container if it exists
        $('.scan-status-message').html('<p><strong>' + escapeHtml(message) + '</strong></p>');
    }

    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

})(jQuery);