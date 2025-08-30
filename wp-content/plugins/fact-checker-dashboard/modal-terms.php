<?php
/**
 * Terms and Conditions Modal for Fact Checker Dashboard
 * This modal appears before fact-checkers can proceed with their first review
 */
?>
<div id="terms-modal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Terms and Conditions</h2>
        </div>
        <div class="modal-body">
            <div class="terms-content">
                <h3>Fact Checker Terms and Conditions</h3>

                <p><strong>Last updated: <?php echo date('F j, Y'); ?></strong></p>

                <h4>1. Introduction</h4>
                <p>Welcome to the Fact Checker Dashboard. By using this service, you agree to these terms and conditions.</p>

                <h4>2. Your Responsibilities</h4>
                <ul>
                    <li>Review content objectively and without bias</li>
                    <li>Maintain confidentiality of all materials</li>
                    <li>Provide accurate and timely fact-checking</li>
                    <li>Follow the established review guidelines</li>
                </ul>

                <h4>3. Review Guidelines</h4>
                <p>When fact-checking content, you must:</p>
                <ul>
                    <li>Verify all claims against reliable sources</li>
                    <li>Document your findings clearly</li>
                    <li>Provide constructive feedback to authors</li>
                    <li>Complete reviews within the specified timeframe</li>
                </ul>

                <h4>4. Decision Categories</h4>
                <div class="decision-info">
                    <div class="decision-item">
                        <strong>Approved:</strong> Content is accurate and can be published
                    </div>
                    <div class="decision-item">
                        <strong>Rejected:</strong> Content contains significant inaccuracies
                    </div>
                    <div class="decision-item">
                        <strong>Revision:</strong> Content needs corrections before publication
                    </div>
                </div>

                <h4>5. Privacy and Confidentiality</h4>
                <p>All materials reviewed are confidential and must not be shared outside the platform.</p>

                <h4>6. Data Retention Policy</h4>
                <p>All data associated with your reviews, including your findings and communications, will be securely stored for a period of one year. After this period, the data will be permanently deleted from our systems.</p>

                <h4>7. Agreement</h4>
                <p>By checking the box below and clicking "I Agree", you acknowledge that you have read and understood these terms and will comply with them.</p>

                <div class="agreement-section">
                    <label class="checkbox-label">
                        <input type="checkbox" id="termsCheckbox">
                        <span class="checkmark"></span>
                        I have read and agree to the Fact Checker Terms and Conditions
                    </label>
                    <div id="termsValidationError" class="validation-error" style="display: none; color: #dc3232; margin-top: 10px;"></div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-agree" id="agreeButton" onclick="agreeToTerms()" disabled>I Agree</button>
        </div>
    </div>
</div>

<style>
/* Terms Modal Styles - Updated to match Learn More modal design */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.7);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 99999;
    padding: 20px;
    box-sizing: border-box;
}

.modal-content {
    background-color: #fff;
    border-radius: 8px;
    max-width: 600px;
    width: 90%;
    max-height: 80vh;
    overflow-y: auto;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
}

.modal-header {
    background: #f9fafb; /* light gray background */
    padding: 20px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-top-left-radius: 8px;
    border-top-right-radius: 8px;
    border-bottom: 1px solid #e5e7eb;
}

.modal-header h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    color: #111827;
}

.modal-body {
    padding: 24px;
}

.terms-content {
    line-height: 1.6;
}

.terms-content h3 {
    color: #111827;
    margin-top: 20px;
    margin-bottom: 10px;
    font-size: 16px;
    font-weight: 600;
}

.terms-content h4 {
    color: #374151;
    margin-top: 15px;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: 600;
}

.terms-content ul {
    margin-left: 20px;
    margin-bottom: 15px;
}

.terms-content li {
    margin-bottom: 5px;
    color: #374151;
}

.decision-info {
    margin: 20px 0;
}

.decision-item {
    padding: 10px;
    margin: 5px 0;
    background: #f9fafb;
    border-left: 4px solid #6b7280;
    color: #374151;
}

.agreement-section {
    margin: 30px 0;
    padding: 20px;
    background: #f9fafb;
    border-radius: 6px;
    border: 1px solid #e5e7eb;
}

.checkbox-label {
    display: flex;
    align-items: center;
    cursor: pointer;
    font-weight: 500;
    color: #374151;
}

.checkbox-label input[type="checkbox"] {
    margin-right: 10px;
    transform: scale(1.2);
}

.checkmark {
    position: relative;
    display: inline-block;
    width: 20px;
    height: 20px;
    margin-right: 10px;
    border: 2px solid #6b7280;
    border-radius: 3px;
}

.checkbox-label input[type="checkbox"]:checked + .checkmark::after {
    content: '✓';
    position: absolute;
    top: -2px;
    left: 2px;
    color: #6b7280;
    font-size: 16px;
    font-weight: bold;
}

.modal-footer {
    padding: 20px 24px;
    background: #f9fafb;
    display: flex;
    justify-content: center;
    align-items: center;
    border-bottom-left-radius: 8px;
    border-bottom-right-radius: 8px;
    border-top: 1px solid #e5e7eb;
}

.btn-agree {
    padding: 10px 24px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    background: #6b7280;
    color: #fff;
    transition: all 0.2s ease;
    min-width: 100px;
}

.btn-agree:hover:not(:disabled) {
    background: #4b5563;
}

.btn-agree:disabled {
    background: #d1d5db;
    cursor: not-allowed;
    color: #9ca3af;
}

/* Responsive styles */
@media (max-width: 768px) {
    .modal-content {
        width: 95%;
        margin: 5% auto;
    }

    .modal-body {
        padding: 20px;
    }
    
    .modal-footer {
        padding: 16px 20px;
    }
}
</style>

<script>
function toggleAgreeButton() {
    var checkbox = document.getElementById('termsCheckbox');
    var agreeButton = document.getElementById('agreeButton');

    if (checkbox.checked) {
        agreeButton.disabled = false;
        agreeButton.classList.remove('btn-disabled');
        agreeButton.classList.add('btn-enabled');
    } else {
        agreeButton.disabled = true;
        agreeButton.classList.remove('btn-enabled');
        agreeButton.classList.add('btn-disabled');
    }
}

function agreeToTerms() {
    var checkbox = document.getElementById('termsCheckbox');
    
    // Validate that checkbox is checked
    if (!checkbox.checked) {
        showValidationError('Please check the box to agree to the terms and conditions.');
        return;
    }
    
    // This function will be handled by the terms-modal.js file
    // But we include it here as a fallback
    if (typeof FCDTermsModal !== 'undefined') {
        FCDTermsModal.agree();
    }
}

function showValidationError(message) {
    // Remove any existing error messages
    var existingError = document.querySelector('.validation-error');
    if (existingError) {
        existingError.remove();
    }
    
    // Create and show error message
    var errorDiv = document.createElement('div');
    errorDiv.className = 'validation-error';
    errorDiv.style.cssText = 'color: #dc3232; background: #f8d7da; padding: 10px; border-radius: 4px; margin: 10px 0; border: 1px solid #f5c6cb;';
    errorDiv.textContent = message;
    
    var agreementSection = document.querySelector('.agreement-section');
    agreementSection.parentNode.insertBefore(errorDiv, agreementSection.nextSibling);
    
    // Scroll to error message
    errorDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>

<style>
.btn-enabled {
    background: #0073aa !important;
    color: #fff !important;
}

.btn-disabled {
    background: #ccc !important;
    color: #666 !important;
    cursor: not-allowed !important;
}

.btn-enabled:hover:not(:disabled) {
    background: #005a87 !important;
    transform: translateY(-1px) !important;
}

.btn-disabled:hover {
    background: #ccc !important;
    transform: none !important;
}
</style>
