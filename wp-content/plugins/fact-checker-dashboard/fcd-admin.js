jQuery(document).ready(function($) {

    // Initialize confirmation modal if available
    if (typeof FCDConfirmationModal !== 'undefined') {
        FCDConfirmationModal.init();
    }

    // Helper function for AJAX calls to reduce repeated code
    function performAjaxAction(button, actionName, successCallback) {
        var postId = button.data('id');

        // Give immediate user feedback
        button.prop('disabled', true).css('opacity', 0.5);

        $.ajax({
            url: ajaxurl, // ajaxurl is a global WordPress variable
            type: 'POST',
            data: {
                action: actionName, // e.g., 'fcd_assign_to_me'
                post_id: postId,
                nonce: fcd_ajax.nonce // Use the nonce passed from PHP
            },
            success: function(response) {
                if (response.success) {
                    // Use modal for success message
                    FCDConfirmationModal.show(
                        'Success',
                        response.data,
                        function() {
                            location.reload(); // Reload the page to see the button changes
                        },
                        null,
                        true
                    );
                } else {
                    // Use modal for error message
                    FCDConfirmationModal.show(
                        'Error',
                        'Error: ' + response.data,
                        function() {
                            button.prop('disabled', false).css('opacity', 1);
                        }
                    );
                }
                
                // Execute custom success callback if provided
                if (typeof successCallback === 'function') {
                    successCallback(response);
                }
            },
            error: function() {
                // Use modal for error message
                FCDConfirmationModal.show(
                    'Error',
                    'An unexpected server error occurred.',
                    function() {
                        button.prop('disabled', false).css('opacity', 1);
                    }
                );
            }
        });
    }

    // Show success notification
    function showSuccessNotification(message, callback) {
        FCDConfirmationModal.show(
            'Success',
            message,
            callback,
            null,
            true
        );
    }

    // Show error notification
    function showErrorNotification(message, callback) {
        FCDConfirmationModal.show(
            'Error',
            message,
            callback
        );
    }

    // --- Event Listeners for each button type ---

    // 1. Assign to Me button
    $('body').on('click', '.assign-btn', function(e) {
        e.preventDefault();
        var button = $(this);
        
        FCDConfirmationModal.show(
            'Assign Request',
            'Are you sure you want to assign this request to yourself? You will be responsible for reviewing this content.',
            function() {
                button.text('Assigning...');
                performAjaxAction(button, 'fcd_assign_to_me');
            }
        );
    });

    // 2. Start Review button
    $('body').on('click', '.start-btn', function(e) {
        e.preventDefault();
        var button = $(this);
        
        FCDConfirmationModal.show(
            'Start Review',
            'Are you sure you want to start reviewing this request now? This will mark the request as in progress.',
            function() {
                button.text('Starting...');
                performAjaxAction(button, 'fcd_start_review');
            }
        );
    });

    // 3. Reassign button - Uses the built-in confirmation modal method
    $('body').on('click', '.reassign-btn', function(e) {
        e.preventDefault();
        var button = $(this);
        var requestId = button.data('id');
        
        FCDConfirmationModal.confirmReassign(requestId, function() {
            button.text('Reassigning...');
            performAjaxAction(button, 'fcd_reassign_request');
        });
    });

    // Handle any other alert messages throughout the system
    $(document).ajaxComplete(function(event, xhr, settings) {
        // This will catch any AJAX responses that might have error messages
        // and convert them to modal notifications
    });

});
