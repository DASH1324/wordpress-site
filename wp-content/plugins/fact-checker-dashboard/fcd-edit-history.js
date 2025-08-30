jQuery(document).ready(function($) {
    // Handle View Details button click
    $('body').on('click', '.fcd-view-details-btn', function(e) {
        e.preventDefault();
        var button = $(this);
        var historyId = button.data('history-id');
        
        // Show loading state
        button.prop('disabled', true).text('Loading...');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'fcd_get_edit_history_details',
                nonce: fcd_edit_history.nonce,
                history_id: historyId
            },
            success: function(response) {
                button.prop('disabled', false).text('View Details');
                
                if (response.success) {
                    // Show details in a modal or alert
                    var details = response.data;
                    var modalContent = `
                        <div class="fcd-edit-history-modal">
                            <h3>Edit History Details</h3>
                            <div class="fcd-history-details">
                                <p><strong>User:</strong> ${details.user}</p>
                                <p><strong>Date:</strong> ${details.date}</p>
                                <p><strong>Summary:</strong> ${details.summary}</p>
                                <hr>
                                <h4>Title:</h4>
                                <div class="fcd-history-title">${details.title}</div>
                                <h4>Content:</h4>
                                <div class="fcd-history-content">${details.content}</div>
                            </div>
                        </div>
                    `;
                    
                    // Use the existing confirmation modal if available
                    if (typeof FCDConfirmationModal !== 'undefined') {
                        FCDConfirmationModal.show(
                            'Edit History Details',
                            modalContent,
                            null,
                            null,
                            true
                        );
                    } else {
                        // Fallback to simple alert
                        alert('Edit History Details:\n\nUser: ' + details.user + 
                              '\nDate: ' + details.date + 
                              '\nSummary: ' + details.summary);
                    }
                } else {
                    alert('Error: ' + response.data);
                }
            },
            error: function() {
                button.prop('disabled', false).text('View Details');
                alert('An error occurred while loading the details.');
            }
        });
    });
    
    // Handle Restore button click
    $('body').on('click', '.fcd-restore-btn', function(e) {
        e.preventDefault();
        var button = $(this);
        var historyId = button.data('history-id');
        
        // Use confirmation modal instead of confirm()
        if (typeof FCDConfirmationModal !== 'undefined') {
            FCDConfirmationModal.confirmRestore(historyId, function() {
                // Show loading state
                button.prop('disabled', true).text('Restoring...');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'fcd_restore_edit_history',
                        nonce: fcd_edit_history.nonce,
                        history_id: historyId
                    },
                    success: function(response) {
                        if (response.success) {
                            // Use modal for success message
                            FCDConfirmationModal.show(
                                'Success',
                                'Version restored successfully! The page will now reload.',
                                function() {
                                    location.reload();
                                },
                                null,
                                true
                            );
                        } else {
                            button.prop('disabled', false).text('Restore This Version');
                            // Use modal for error message
                            FCDConfirmationModal.show(
                                'Error',
                                'Error: ' + response.data,
                                function() {
                                    button.prop('disabled', false).text('Restore This Version');
                                }
                            );
                        }
                    },
                    error: function() {
                        button.prop('disabled', false).text('Restore This Version');
                        // Use modal for error message
                        FCDConfirmationModal.show(
                            'Error',
                            'An unexpected server error occurred while restoring the version.',
                            function() {
                                button.prop('disabled', false).text('Restore This Version');
                            }
                        );
                    }
                });
            });
        } else {
            // Fallback to confirm dialog if modal not available
            if (confirm('Are you sure you want to restore this version? This will replace the current content.')) {
                // Show loading state
                button.prop('disabled', true).text('Restoring...');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'fcd_restore_edit_history',
                        nonce: fcd_edit_history.nonce,
                        history_id: historyId
                    },
                    success: function(response) {
                        if (response.success) {
                            alert('Version restored successfully! The page will now reload.');
                            location.reload();
                        } else {
                            button.prop('disabled', false).text('Restore This Version');
                            alert('Error: ' + response.data);
                        }
                    },
                    error: function() {
                        button.prop('disabled', false).text('Restore This Version');
                        alert('An error occurred while restoring the version.');
                    }
                });
            }
        }
    });
});
