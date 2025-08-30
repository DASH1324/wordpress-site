<?php
/**
 * Confirmation Modal Template for Fact Checker Dashboard
 * Reusable confirmation modal for various actions
 */
?>
<div id="confirmation-modal" class="modal-overlay" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="confirmation-title">Confirm Action</h2>
            <button class="close-button" onclick="FCDConfirmationModal.close()">&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmation-message">Are you sure you want to proceed with this action?</p>
        </div>
        <div class="modal-footer">
            <button class="modal-btn btn-cancel" onclick="FCDConfirmationModal.close()">Cancel</button>
            <button class="modal-btn btn-confirm" id="confirm-action-btn">Confirm</button>
        </div>
    </div>
</div>

<style>
/* Confirmation Modal Styles - Updated to match Learn More modal design */
#confirmation-modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.7);
    z-index: 99999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    box-sizing: border-box;
}

#confirmation-modal .modal-content {
    background-color: #fff;
    border-radius: 8px;
    max-width: 500px;
    width: 90%;
    max-height: 80vh;
    overflow-y: auto;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
}

#confirmation-modal .modal-header {
    background: #f9fafb; /* light gray background */
    padding: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-top-left-radius: 8px;
    border-top-right-radius: 8px;
    border-bottom: 1px solid #e5e7eb;
}

#confirmation-modal .modal-header h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    color: #111827;
}

#confirmation-modal .close-button {
    background: none;
    border: none;
    color: #6b7280;
    font-size: 24px;
    cursor: pointer;
    line-height: 1;
    padding: 0;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
}

#confirmation-modal .close-button:hover,
#confirmation-modal .close-button:focus {
    color: #111827; /* dark on hover */
}

#confirmation-modal .modal-body {
    padding: 24px;
    text-align: center;
}

#confirmation-modal .modal-body p {
    margin: 0;
    font-size: 16px;
    line-height: 1.5;
    color: #374151;
}

#confirmation-modal .modal-footer {
    padding: 20px 24px;
    background: #f9fafb;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom-left-radius: 8px;
    border-bottom-right-radius: 8px;
    border-top: 1px solid #e5e7eb;
}

#confirmation-modal .modal-btn {
    padding: 12px 20px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 500;
    font-size: 14px;
    transition: all 0.2s ease;
    flex: 1;
}

#confirmation-modal .btn-cancel {
    background: #d1d5db;
    color: #374151;
}

#confirmation-modal .btn-cancel:hover {
    background: #cdd2daff;
    color: #111827;
}

#confirmation-modal .btn-confirm {
    background: #3b82f6;
    color: white;
}

#confirmation-modal .btn-confirm:hover {
    background: #2563eb;
}

/* Action-specific button styles that can be applied via JavaScript */
#confirmation-modal .btn-confirm.danger {
    background: #dc3232;
}

#confirmation-modal .btn-confirm.danger:hover {
    background: #b32d2d;
}

#confirmation-modal .btn-confirm.success {
    background: #46b450;
}

#confirmation-modal .btn-confirm.success:hover {
    background: #3e9c47;
}

#confirmation-modal .btn-confirm.warning {
    background: #f59e0b;
}

#confirmation-modal .btn-confirm.warning:hover {
    background: #d97706;
}

/* Responsive styles */
@media (max-width: 768px) {
    #confirmation-modal .modal-content {
        width: 95%;
        margin: 5% auto;
    }
    
    #confirmation-modal .modal-body {
        padding: 20px;
    }
    
    #confirmation-modal .modal-footer {
        padding: 16px 20px;
        flex-direction: column;
        gap: 10px;
    }
    
    #confirmation-modal .modal-btn {
        width: 100%;
    }
}
</style>