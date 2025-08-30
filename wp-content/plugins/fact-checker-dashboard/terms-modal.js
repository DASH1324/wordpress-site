/**
 * Terms and Conditions Modal JavaScript
 * Handles the display and agreement functionality for fact-checkers
 */

(function($) {
    'use strict';

    var termsModalInitialized = false;

    // Enhanced check for terms agreement
    function checkTermsAgreement() {
        if (!fcdTermsData.isFactChecker) {
            console.log('FCD Terms: User is not a fact checker');
            return;
        }

        $.ajax({
            url: fcdTermsData.ajaxurl,
            type: 'POST',
            data: {
                action: 'fcd_check_terms_status',
                nonce: fcdTermsData.nonce
            },
            success: function(response) {
                if (response.success) {
                    if (response.data.has_agreed) {
                        localStorage.setItem('fcd_terms_agreed', 'true');
                        console.log('FCD Terms: User has already agreed (server)');
                    } else {
                        console.log('FCD Terms: User has not agreed, showing modal');
                        showTermsModal();
                    }
                } else {
                    console.log('FCD Terms: Server check failed, falling back to localStorage');
                    if (localStorage.getItem('fcd_terms_agreed') !== 'true') {
                        showTermsModal();
                    }
                }
            },
            error: function() {
                console.log('FCD Terms: AJAX error, falling back to localStorage');
                if (localStorage.getItem('fcd_terms_agreed') !== 'true') {
                    showTermsModal();
                }
            }
        });
    }

    // Show the terms modal
    function showTermsModal() {
        console.log('FCD Terms: Showing terms modal');
        
        if ($('#terms-modal').length) {
            $('#terms-modal').fadeIn(200);
            $('body').addClass('modal-open');
            return;
        }

        loadTermsModal();
    }

    // Load terms modal content
    function loadTermsModal() {
        $.ajax({
            url: fcdTermsData.ajaxurl,
            type: 'POST',
            data: {
                action: 'fcd_load_terms_modal',
                nonce: fcdTermsData.nonce
            },
            success: function(response) {
                if (response.success) {
                    $('body').append(response.data.html);
                    $('#terms-modal').fadeIn(200);
                    $('body').addClass('modal-open');
                    bindModalEvents();
                    $('body').css('overflow', 'hidden');
                } else {
                    console.error('FCD Terms: Failed to load modal content');
                }
            },
            error: function() {
                console.error('FCD Terms: Error loading modal content');
            }
        });
    }

    // Close terms modal
    function closeTermsModal() {
        $('#terms-modal').fadeOut(200, function() {
            $(this).remove();
            $('body').removeClass('modal-open').css('overflow', 'auto');
        });
    }

    // Handle terms agreement
    function agreeToTerms() {
        var checkbox = $('#termsCheckbox');
        var validationError = $('#termsValidationError');
        
        // Clear previous validation errors
        validationError.hide().text('');
        
        // Validate checkbox
        if (!checkbox.is(':checked')) {
            validationError.text('Please check the box to agree to the terms and conditions.').show();
            checkbox.focus();
            return;
        }

        $('#agreeButton').prop('disabled', true).text('Processing...');
        localStorage.setItem('fcd_terms_agreed', 'true');
        
        $.ajax({
            url: fcdTermsData.ajaxurl,
            type: 'POST',
            data: {
                action: 'fcd_agree_to_terms',
                nonce: fcdTermsData.nonce
            },
            success: function(response) {
                if (response.success) {
                    console.log('FCD Terms: Agreement saved successfully');
                    closeTermsModal();
                    
                    if (fcdTermsData.showSuccessMessage) {
                        showSuccessMessage('Thank you for agreeing to the terms. You can now proceed with fact-checking.');
                    }
                } else {
                    validationError.text('Error saving agreement. Please try again.').show();
                    $('#agreeButton').prop('disabled', false).text('I Agree');
                }
            },
            error: function() {
                validationError.text('Network error. Please check your connection and try again.').show();
                $('#agreeButton').prop('disabled', false).text('I Agree');
            }
        });
    }

    // Show success message
    function showSuccessMessage(message) {
        var $notice = $('<div class="notice notice-success is-dismissible"><p>' + message + '</p></div>');
        $('.wrap').prepend($notice);
        
        setTimeout(function() {
            $notice.fadeOut(300, function() {
                $(this).remove();
            });
        }, 5000);
    }

    // Bind modal events for terms modal
    function bindModalEvents() {
        if (termsModalInitialized) return;
        termsModalInitialized = true;

        $(document).on('click', '.btn-agree', function(e) {
            e.preventDefault();
            e.stopPropagation();
            agreeToTerms();
        });

        $(document).on('change', '#termsCheckbox', function() {
            var agreeButton = $('#agreeButton');
            agreeButton.prop('disabled', !this.checked);
        });
    }

    // Page detection
    function isRelevantPage() {
        var currentPage = window.location.href.toLowerCase();
        var currentAdminPage = getCurrentAdminPage();
        
        var relevantPages = [
            'fact_checker_dashboard',
            'fact_checker_review_requests',
            'fact_check_review',
            'admin.php?page=fact_checker_dashboard',
            'admin.php?page=fact_checker_review_requests',
            'admin.php?page=fact_check_review'
        ];
        
        return relevantPages.some(function(page) {
            return currentPage.indexOf(page) !== -1 || currentAdminPage === page;
        });
    }

    function getCurrentAdminPage() {
        var urlParams = new URLSearchParams(window.location.search);
        return urlParams.get('page') || '';
    }

    // Init
    $(document).ready(function() {
        if (typeof fcdTermsData !== 'undefined' && fcdTermsData.isFactChecker) {
            console.log('FCD Terms: Initializing for fact checker');
            
            if (isRelevantPage()) {
                console.log('FCD Terms: On relevant page, checking agreement');
                setTimeout(checkTermsAgreement, 500);
            } else {
                console.log('FCD Terms: Not on relevant page:', window.location.href);
            }
        } else {
            console.log('FCD Terms: Not a fact checker or data not available');
        }
    });

    // Expose functions globally
    window.FCDTermsModal = {
        show: showTermsModal,
        close: closeTermsModal,
        agree: agreeToTerms,
        check: checkTermsAgreement
    };

})(jQuery);
