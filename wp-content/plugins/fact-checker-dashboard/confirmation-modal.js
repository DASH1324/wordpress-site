/**
 * Confirmation Modal JavaScript for Fact Checker Dashboard
 * Handles reusable confirmation modals for various actions
 */

(function($) {
    'use strict';

    var confirmationModalInitialized = false;
    var currentCallback = null;
    var currentCallbackData = null;

    // Show confirmation modal
    function showConfirmationModal(title, message, confirmCallback, callbackData, isSuccess) {
        console.log('FCD Confirmation: Showing modal for', title);
        
        // Set modal content
        $('#confirmation-title').text(title);
        $('#confirmation-message').text(message);
        
        // Set button style based on action type
        var confirmBtn = $('#confirm-action-btn');
        if (isSuccess) {
            confirmBtn.removeClass('btn-confirm').addClass('btn-confirm success');
            confirmBtn.text('Confirm');
        } else {
            confirmBtn.removeClass('btn-confirm success').addClass('btn-confirm');
            confirmBtn.text('Confirm');
        }
        
        // Store callback and data
        currentCallback = confirmCallback;
        currentCallbackData = callbackData;
        
        // Show modal
        $('#confirmation-modal').fadeIn(200);
        $('body').addClass('modal-open').css('overflow', 'hidden');
        
        // Focus on cancel button for accessibility
        setTimeout(function() {
            $('.btn-cancel').focus();
        }, 100);
    }

    // Close confirmation modal
    function closeConfirmationModal() {
        console.log('FCD Confirmation: Closing modal');
        $('#confirmation-modal').fadeOut(200, function() {
            $('body').removeClass('modal-open').css('overflow', 'auto');
            // Clear callbacks
            currentCallback = null;
            currentCallbackData = null;
        });
    }

    // Execute confirmed action
    function executeConfirmedAction() {
        if (typeof currentCallback === 'function') {
            if (currentCallbackData) {
                currentCallback(currentCallbackData);
            } else {
                currentCallback();
            }
        }
        closeConfirmationModal();
    }

    // Bind modal events
    function bindConfirmationModalEvents() {
        if (confirmationModalInitialized) return;
        confirmationModalInitialized = true;

        // Confirm button click
        $(document).on('click', '#confirm-action-btn', function(e) {
            e.preventDefault();
            executeConfirmedAction();
        });

        // Close button and overlay
        $(document).on('click', '#confirmation-modal .close-button, #confirmation-modal', function(e) {
            if (e.target === this || $(e.target).hasClass('close-button')) {
                closeConfirmationModal();
            }
        });

        // ESC key to close
        $(document).on('keydown', function(e) {
            if (e.keyCode === 27 && $('#confirmation-modal').is(':visible')) {
                closeConfirmationModal();
            }
        });

        // Enter key to confirm when focused on confirm button
        $(document).on('keydown', '#confirm-action-btn', function(e) {
            if (e.keyCode === 13) {
                e.preventDefault();
                executeConfirmedAction();
            }
        });
    }

    // Initialize confirmation modal
    function initConfirmationModal() {
        if ($('#confirmation-modal').length === 0) {
            console.error('FCD Confirmation: Modal HTML not found');
            return false;
        }
        
        bindConfirmationModalEvents();
        console.log('FCD Confirmation: Modal initialized');
        return true;
    }

    // Public API for confirmation modals
    window.FCDConfirmationModal = {
        show: function(title, message, confirmCallback, callbackData, isSuccess) {
            showConfirmationModal(title, message, confirmCallback, callbackData, isSuccess);
        },
        
        close: closeConfirmationModal,
        
        confirmReassign: function(requestId, callback) {
            this.show(
                'Reassign Request',
                'Are you sure you want to reassign this request? It will be returned to the unassigned pool for other fact-checkers to pick up.',
                callback,
                requestId
            );
        },
        
        confirmDecision: function(requestId, decision, callback) {
            var decisionText = decision.charAt(0).toUpperCase() + decision.slice(1);
            var message = '';
            
            switch(decision) {
                case 'approved':
                    message = 'Are you sure you want to approve this post? The author will not be able to make further edits.';
                    break;
                case 'rejected':
                    message = 'Are you sure you want to reject this post? The author will need to submit a new request.';
                    break;
                case 'revision':
                    message = 'Are you sure you want to request revisions? The author will be asked to make changes.';
                    break;
            }
            
            this.show(
                'Submit Decision',
                message,
                callback,
                {requestId: requestId, decision: decision},
                decision === 'approved'
            );
        },
        
        confirmRestore: function(historyId, callback) {
            this.show(
                'Restore Version',
                'Are you sure you want to restore this version? This action will replace the current content and cannot be undone.',
                callback,
                historyId
            );
        },
        
        init: initConfirmationModal
    };

    // Auto-initialize on document ready
    $(document).ready(function() {
        setTimeout(function() {
            if (typeof FCDConfirmationModal !== 'undefined') {
                FCDConfirmationModal.init();
            }
        }, 1000);
    });

})(jQuery);
