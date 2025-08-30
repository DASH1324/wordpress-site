<?php

/*
Plugin Name: Fact Checker Dashboard
Description: Adds a Fact Checker role with a custom dashboard and no posting privileges.
Version: 6.3 (UI Cleanup for Fact Checker)
*/

add_action('admin_head', function() {
    ?>
    <style>
        .fcd-status {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 12px;
            text-transform: capitalize;
        }
        .fcd-status-pending {
            background-color: #fab700ff;
            color: #ffffffff;
        }
        .fcd-status-in_progress {
            background-color: #72aee6;
            color: #ffffff;
        }
        .fcd-status-completed {
            background-color: #46b450;
            color: #ffffff;
        }
    </style>
    <?php
});

register_activation_hook(__FILE__, function() {
    // 1. Add the Fact Checker Role on activation
    fcd_add_fact_checker_role();

    // 2. Create database tables for notifications
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

    // Table for Fact Checker notifications
    $table_fact_checkers = $wpdb->prefix . 'fact_checker_notifications';
    $sql_fact_checkers = "CREATE TABLE IF NOT EXISTS $table_fact_checkers (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        message TEXT NOT NULL,
        link VARCHAR(255) DEFAULT '',
        is_read TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $charset;";
    dbDelta($sql_fact_checkers);

    // Table for Author notifications
    $table_authors = $wpdb->prefix . 'fcd_author_notifications';
    $sql_authors = "CREATE TABLE IF NOT EXISTS $table_authors (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        message TEXT NOT NULL,
        link VARCHAR(255) DEFAULT '',
        is_read TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $charset;";
    dbDelta($sql_authors);

    // Table for Author edit history
    $table_edit_history = $wpdb->prefix . 'fcd_author_edit_history';
    $sql_edit_history = "CREATE TABLE IF NOT EXISTS $table_edit_history (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        post_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        post_title TEXT,
        post_content LONGTEXT,
        changes_summary TEXT,
        restored_from_id BIGINT UNSIGNED DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX post_id_index (post_id),
        INDEX user_id_index (user_id),
        INDEX created_at_index (created_at)
    ) $charset;";
    dbDelta($sql_edit_history);
});


// 1. Add Fact Checker role (no post creation)
function fcd_add_fact_checker_role() {
    // Remove role first to ensure capabilities are updated on reactivation
    remove_role('fact_checker');
    
    // Create Fact Checker role (restricted capabilities)
    add_role(
        'fact_checker',
        'Fact Checker',
        array(
            'read'              => true,
            'edit_posts'        => true, // Needed to view the 'review_request' CPT edit screen
            'edit_others_posts' => true, // Needed to be assigned requests
            'publish_posts'     => false,
            'delete_posts'      => false,
            'moderate_comments' => true
        )
    );

    // Give 'submit_review_request' capability to admins, editors, and authors
    $roles = array('administrator', 'editor', 'author');
    foreach ($roles as $role_name) {
        $role = get_role($role_name);
        if ($role && !$role->has_cap('submit_review_request')) {
            $role->add_cap('submit_review_request');
        }
    }
}
register_activation_hook(__FILE__, 'fcd_add_fact_checker_role');
add_action('init', 'fcd_add_fact_checker_role');

// --- Restrict post visibility for Authors, allow Admins to see all ---
function fcd_filter_posts_for_authors($query) {
    if (is_admin() && $query->is_main_query() && !wp_doing_ajax()) {
        $screen = get_current_screen();
        if ($screen && $screen->id === 'edit-post') {
            if (!current_user_can('edit_others_posts')) {
                $query->set('author', get_current_user_id());
            }
        }
    }
}
add_action('pre_get_posts', 'fcd_filter_posts_for_authors');


// --- MODIFIED: HIDE EDIT/QUICK EDIT AND ADD COMMENT ICON ---
function fcd_add_review_request_link($actions, $post) {
    if (current_user_can('manage_options') && $post->post_author != get_current_user_id()) {
        unset($actions['edit']);
        unset($actions['inline']);
        return $actions;
    }

    if (current_user_can('submit_review_request') && $post->post_type === 'post') {
        $latest_review_query = new WP_Query([
            'post_type'      => 'review_request',
            'posts_per_page' => 1,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => [
                [
                    'key'   => '_original_post_id',
                    'value' => $post->ID,
                ],
            ],
            'post_status'    => ['pending', 'in_progress', 'completed', 'publish'],
        ]);

        if ($latest_review_query->have_posts()) {
            $latest_review = $latest_review_query->posts[0];
            $decision = get_post_meta($latest_review->ID, '_fact_check_decision', true);
            $status = get_post_status($latest_review->ID);
            $comment = get_post_meta($latest_review->ID, '_fact_check_comment', true);
            $comment_icon = '';
            if (!empty($comment)) {
                $comment_icon = ' <a href="#" class="fcd-view-comment-trigger" title="View Fact-Checker Comment" data-comment="' . esc_attr($comment) . '"><span class="dashicons dashicons-format-chat"></span></a>';
            }

            if ($status === 'completed' && $decision) {
                $status_html = '';
                if ($decision === 'approved') {
                    $status_html = '<strong style="color: #28a745;">Approved</strong>';
                    unset($actions['edit']);
                    unset($actions['inline']);
                } elseif ($decision === 'rejected') {
                    $status_html = '<strong style="color: #dc3232;">Rejected</strong>';
                    $url = wp_nonce_url(admin_url('admin-post.php?action=fcd_submit_review&post_id=' . $post->ID), 'fcd_submit_review_' . $post->ID);
                    $actions['submit_review_again'] = '<a href="' . esc_url($url) . '">Submit Again</a>';
                } elseif ($decision === 'revision') {
                    $status_html = '<strong style="color: #ffb900;">Needs Revision</strong>';
                    $url = wp_nonce_url(admin_url('admin-post.php?action=fcd_submit_review&post_id=' . $post->ID), 'fcd_submit_review_' . $post->ID);
                    $actions['submit_review_again'] = '<a href="' . esc_url($url) . '">Submit Again</a>';
                }
                $actions['fact_check_status'] = $status_html . $comment_icon;
            } else {
                $actions['fact_check_status'] = '<strong>Submitted for Review</strong>';
            }
        } else {
            $url = wp_nonce_url(admin_url('admin-post.php?action=fcd_submit_review&post_id=' . $post->ID), 'fcd_submit_review_' . $post->ID);
            $actions['submit_review'] = '<a href="' . esc_url($url) . '">Submit for Fact Check</a>';
        }
    }
    return $actions;
}
add_filter('post_row_actions', 'fcd_add_review_request_link', 10, 2);


// --- AUTHOR EDIT HISTORY FUNCTIONALITY ---
/**
 * --- CORRECTED: AUTHOR EDIT HISTORY FUNCTIONALITY ---
 * Uses the 'post_updated' hook to accurately compare the post before and after changes.
 */
function fcd_capture_author_edit_history($post_id, $post_after, $post_before) {
    // Basic checks to prevent running on irrelevant updates
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    if ($post_after->post_type !== 'post') return;

    // MODIFIED: This check now allows Admins/Editors to be tracked.
    // Only stops users who cannot edit posts at all.
    if (!current_user_can('edit_post', $post_id)) return;

    // Check if there are actual content or title changes to log
    if ($post_before->post_content == $post_after->post_content && $post_before->post_title == $post_after->post_title) {
        return; // No changes to log, so we exit.
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'fcd_author_edit_history';
    
    // Use the $post_before and $post_after objects to generate the summary
    $changes_summary = fcd_generate_changes_summary($post_before, $post_after);

    $wpdb->insert(
        $table_name,
        [
            'post_id'         => $post_id,
            'user_id'         => get_current_user_id(),
            // We save the "after" state as the content for this history entry
            'post_title'      => $post_after->post_title,
            'post_content'    => $post_after->post_content,
            'changes_summary' => $changes_summary,
            'created_at'      => current_time('mysql')
        ],
        ['%d', '%d', '%s', '%s', '%s', '%s']
    );
}
// Use the 'post_updated' hook instead of 'save_post'
add_action('post_updated', 'fcd_capture_author_edit_history', 10, 3);

function fcd_generate_changes_summary($old_post, $new_post) {
    $changes = [];
    if ($old_post->post_title !== $new_post->post_title) $changes[] = 'Title updated';
    
    $old_content = strip_tags($old_post->post_content);
    $new_content = strip_tags($new_post->post_content);
    if ($old_content !== $new_content) {
        $old_length = strlen($old_content);
        $new_length = strlen($new_content);
        if ($new_length > $old_length) $changes[] = 'Content expanded (' . ($new_length - $old_length) . ' chars added)';
        elseif ($new_length < $old_length) $changes[] = 'Content reduced (' . ($old_length - $new_length) . ' chars removed)';
        else $changes[] = 'Content modified';
    }
    return !empty($changes) ? implode(', ', $changes) : 'Minor edits';
}

function fcd_get_edit_history($post_id) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'fcd_author_edit_history';
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE post_id = %d ORDER BY created_at DESC", $post_id));
}

function fcd_get_edit_history_entry($history_id) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'fcd_author_edit_history';
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $history_id));
}

// --- AJAX HANDLERS FOR NEW MODAL-BASED EDIT HISTORY ---

// AJAX handler to fetch the rendered edit history list for the modal.
add_action('wp_ajax_fcd_get_history_list', function() {
    check_ajax_referer('fcd_edit_history_nonce', 'nonce');
    if (!current_user_can('edit_posts') || !isset($_POST['post_id'])) {
        wp_send_json_error('Unauthorized or missing data.');
    }

    $post_id = intval($_POST['post_id']);
    $edit_history = fcd_get_edit_history($post_id);

    if (empty($edit_history)) {
        wp_send_json_success(['html' => '<div class="fcd-edit-history-list" style="padding: 20px;">No custom edit history found for this post.</div>']);
        return;
    }

    // Build the HTML for the history list
    $html = '<div class="fcd-edit-history-container"><div class="fcd-edit-history-list">';
    foreach ($edit_history as $entry) {
        $user = get_userdata($entry->user_id);
        $username = $user ? $user->display_name : 'Unknown User';
        $date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($entry->created_at));
        
        $html .= '<div class="fcd-edit-history-item">';
        $html .= '  <div class="fcd-edit-history-header">';
        $html .= '    <span class="fcd-edit-history-user">' . esc_html($username) . '</span>';
        $html .= '    <span class="fcd-edit-history-date">' . esc_html($date) . '</span>';
        $html .= '  </div>';
        $html .= '  <div class="fcd-edit-history-summary">' . esc_html($entry->changes_summary) . '</div>';
        $html .= '  <div class="fcd-edit-history-actions">';
        $html .= '    <button class="button fcd-view-details-btn" data-history-id="' . esc_attr($entry->id) . '">View Details</button>';
        $html .= '    <button class="button fcd-restore-btn" data-history-id="' . esc_attr($entry->id) . '">Restore This Version</button>';
        $html .= '  </div>';
        $html .= '</div>';
    }
    $html .= '</div></div>';

    wp_send_json_success(['html' => $html]);
});

add_action('wp_ajax_fcd_get_edit_history_details', function() {
    check_ajax_referer('fcd_edit_history_nonce', 'nonce');
    if (!current_user_can('edit_posts')) wp_send_json_error('Unauthorized');
    $history_id = intval($_POST['history_id']);
    $entry = fcd_get_edit_history_entry($history_id);
    if (!$entry) wp_send_json_error('History entry not found');
    $user = get_userdata($entry->user_id);
    $username = $user ? $user->display_name : 'Unknown User';
    $date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($entry->created_at));
    wp_send_json_success(['title' => $entry->post_title, 'content' => wpautop($entry->post_content), 'user' => $username, 'date' => $date, 'summary' => $entry->changes_summary]);
});

add_action('wp_ajax_fcd_restore_edit_history', function() {
    check_ajax_referer('fcd_edit_history_nonce', 'nonce');
    if (!current_user_can('edit_posts')) wp_send_json_error('Unauthorized');
    $history_id = intval($_POST['history_id']);
    $entry = fcd_get_edit_history_entry($history_id);
    if (!$entry) wp_send_json_error('History entry not found');
    $updated = wp_update_post(['ID' => $entry->post_id, 'post_title' => $entry->post_title, 'post_content' => $entry->post_content]);
    if (is_wp_error($updated)) wp_send_json_error('Failed to restore version');
    global $wpdb;
    $table_name = $wpdb->prefix . 'fcd_author_edit_history';
    $wpdb->update($table_name, ['restored_from_id' => $history_id], ['id' => $history_id], ['%d'], ['%d']);
    wp_send_json_success('Version restored successfully');
});


// --- START: ADDED SCRIPT AND STYLE FOR AUTHOR EDIT HISTORY MODAL ---
/**
 * Adds the necessary CSS and JavaScript to the admin footer for the
 * Author Edit History modal interface to function correctly.
 */
add_action('admin_footer', 'fcd_add_edit_history_modal_and_scripts');
function fcd_add_edit_history_modal_and_scripts() {
    // Only run this on the post edit screen.
    $screen = get_current_screen();
    if ( ! $screen || $screen->id !== 'post' ) {
        return;
    }
    ?>
    <style>
        /* Styles for the Edit History list */
        .fcd-edit-history-list {
            max-height: 50vh;
            overflow-y: auto;
            border: 1px solid #ddd;
            background: #fff;
        }
        .fcd-edit-history-item {
            padding: 10px 12px;
            border-bottom: 1px solid #eee;
        }
        .fcd-edit-history-item:last-child {
            border-bottom: none;
        }
        .fcd-edit-history-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }
        .fcd-edit-history-user {
            font-weight: bold;
            color: #2c3338;
        }
        .fcd-edit-history-date {
            font-size: 12px;
            color: #777;
        }
        .fcd-edit-history-summary {
            font-style: italic;
            color: #555;
            margin-bottom: 10px;
            font-size: 13px;
        }
        .fcd-edit-history-actions .button {
            margin-right: 5px;
        }

        /* Generic styles for all modals */
        .fcd-history-modal {
            display: none;
            position: fixed;
            z-index: 99999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.6);
        }
        .fcd-history-modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 0;
            border: 1px solid #888;
            width: 80%;
            max-width: 700px;
            box-shadow: 0 4px 8px 0 rgba(0,0,0,0.2);
            border-radius: 4px;
            overflow: hidden;
        }
        .fcd-history-modal-header {
            padding: 15px 20px;
            background-color: #23282d;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .fcd-history-modal-header h2 {
            margin: 0;
            font-size: 18px;
        }
        .fcd-history-modal-close {
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }
        .fcd-history-modal-close:hover {
            color: white;
        }
        .fcd-history-modal-body {
            padding: 20px;
            max-height: 70vh;
            overflow-y: auto;
        }
        .fcd-history-modal-body h3 {
            margin-top: 0;
            border-bottom: 1px solid #ddd;
            padding-bottom: 10px;
        }
        .fcd-history-modal-body-content {
            background: #fdfdfd;
            border: 1px solid #ddd;
            padding: 15px;
            margin-top: 10px;
        }
        .fcd-history-modal-footer {
            padding: 15px 20px;
            background-color: #f1f1f1;
            text-align: right;
            border-top: 1px solid #ddd;
        }
    </style>
    
    <!-- HTML structure for the History List modal -->
    <div id="fcdHistoryListModal" class="fcd-history-modal">
      <div class="fcd-history-modal-content">
        <div class="fcd-history-modal-header">
          <h2>Post Edit History</h2>
          <span class="fcd-history-modal-close">&times;</span>
        </div>
        <div id="fcdHistoryListModalBody" class="fcd-history-modal-body">
            <!-- Content will be loaded here via AJAX -->
        </div>
        <div class="fcd-history-modal-footer">
            <button class="button button-large fcd-history-modal-close-btn">Close</button>
        </div>
      </div>
    </div>
    
    <!-- HTML structure for the Details modal -->
    <div id="fcdHistoryDetailsModal" class="fcd-history-modal">
      <div class="fcd-history-modal-content">
        <div class="fcd-history-modal-header">
          <h2>Version Details</h2>
          <span class="fcd-history-modal-close">&times;</span>
        </div>
        <div id="fcdHistoryDetailsModalBody" class="fcd-history-modal-body">
            <!-- Content will be loaded here via AJAX -->
        </div>
        <div class="fcd-history-modal-footer">
            <button class="button button-large fcd-history-modal-close-btn">Close</button>
        </div>
      </div>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        const postId = <?php echo get_the_ID(); ?>;
        const nonce = '<?php echo wp_create_nonce("fcd_edit_history_nonce"); ?>';

        // Use a timer to wait for the Gutenberg sidebar to render
        const injectClock = setInterval(function() {
            const revisionsPanel = $('.edit-post-post-status__row:contains("Revisions")');
            if (revisionsPanel.length > 0 && $('#fcd-history-clock-trigger').length === 0) {
                clearInterval(injectClock);
                const clockButton = $('<div class="edit-post-post-status__row" style="border-top: 1px solid #e0e0e0; margin-top: 8px; padding-top: 8px;"><button type="button" id="fcd-history-clock-trigger" class="components-button is-link" style="text-decoration: none;"><span class="dashicons dashicons-backup" style="vertical-align: text-bottom; margin-right: 4px;"></span>View Custom Edit History</button></div>');
                revisionsPanel.after(clockButton);
            }
        }, 500);

        // --- Event handler for the new clock icon ---
        $(document).on('click', '#fcd-history-clock-trigger', function(e) {
            e.preventDefault();
            const modal = $('#fcdHistoryListModal');
            const modalBody = $('#fcdHistoryListModalBody');
            
            modalBody.html('<div class="spinner is-active" style="margin: 20px auto; float: none;"></div>');
            modal.css('display', 'block');

            $.post(ajaxurl, {
                action: 'fcd_get_history_list',
                nonce: nonce,
                post_id: postId
            }, function(response) {
                if (response.success) {
                    modalBody.html(response.data.html);
                } else {
                    modalBody.html('<p class="error">Error: Could not load history.</p>');
                }
            }).fail(function() {
                modalBody.html('<p class="error">An unexpected error occurred. Please try again.</p>');
            });
        });
        
        // --- Event handler for "View Details" button (DELEGATED) ---
        $(document).on('click', '.fcd-view-details-btn', function() {
            var historyId = $(this).data('history-id');
            var button = $(this);
            button.prop('disabled', true).text('Loading...');
            
            var modal = $('#fcdHistoryDetailsModal');
            var modalBody = $('#fcdHistoryDetailsModalBody');
            
            modalBody.html('<div class="spinner is-active" style="margin: 20px auto; float: none;"></div>');
            modal.css('display', 'block');

            $.post(ajaxurl, {
                action: 'fcd_get_edit_history_details',
                nonce: nonce,
                history_id: historyId
            }, function(response) {
                button.prop('disabled', false).text('View Details');
                if (response.success) {
                    var data = response.data;
                    var html = '<h3>' + $('<div />').text(data.title).html() + '</h3>' +
                               '<p><strong>By:</strong> ' + data.user + ' | <strong>On:</strong> ' + data.date + '</p>' +
                               '<p><strong>Changes:</strong> ' + data.summary + '</p>' +
                               '<hr>' +
                               '<h4>Content:</h4>' +
                               '<div class="fcd-history-modal-body-content">' + data.content + '</div>';
                    modalBody.html(html);
                } else {
                    modalBody.html('<p class="error">Error: ' + response.data + '</p>');
                }
            }).fail(function() {
                button.prop('disabled', false).text('View Details');
                modalBody.html('<p class="error">An unexpected error occurred. Please try again.</p>');
            });
        });

        // --- Event handler for "Restore This Version" button (DELEGATED) ---
        $(document).on('click', '.fcd-restore-btn', function() {
            if (!confirm('Are you sure you want to restore this version? Any unsaved changes in the editor will be lost.')) {
                return;
            }

            var historyId = $(this).data('history-id');
            var button = $(this);
            button.prop('disabled', true).text('Restoring...');

            $.post(ajaxurl, {
                action: 'fcd_restore_edit_history',
                nonce: nonce,
                history_id: historyId
            }, function(response) {
                if (response.success) {
                    alert('Version restored successfully! The page will now reload to show the changes.');
                    window.location.reload();
                } else {
                    button.prop('disabled', false).text('Restore This Version');
                    alert('Error: ' + response.data);
                }
            }).fail(function() {
                button.prop('disabled', false).text('Restore This Version');
                alert('An unexpected error occurred while restoring. Please try again.');
            });
        });

        // --- Handlers to close ALL modals ---
        $(document).on('click', '.fcd-history-modal-close, .fcd-history-modal-close-btn', function() {
            $(this).closest('.fcd-history-modal').css('display', 'none');
        });

        $(window).on('click', function(event) {
            if ($(event.target).is('.fcd-history-modal')) {
                $(event.target).css('display', 'none');
            }
        });
        
        $(document).on('keydown', function(event) {
            if (event.key === "Escape") {
                $('.fcd-history-modal').css('display', 'none');
            }
        });
    });
    </script>
    <?php
}
// --- END: MODIFIED SCRIPT AND STYLE FOR AUTHOR EDIT HISTORY ---


// --- PREVENT AUTHORS FROM EDITING APPROVED POSTS ---
function fcd_prevent_editing_approved_posts($allcaps, $caps, $args) {
    // Check if the capability being checked is 'edit_post'
    if (isset($caps[0]) && $caps[0] === 'edit_post') {
        $post_id = isset($args[2]) ? $args[2] : null;

        // Ensure we have a valid post ID and it's a 'post' type
        if (!$post_id || get_post_type($post_id) !== 'post') {
            return $allcaps;
        }

        $user_id = get_current_user_id();

        // This logic applies ONLY to the post's author, not to admins/editors
        // `!user_can(..., 'edit_others_posts')` is a reliable way to check for author-level users
        if (get_post_field('post_author', $post_id) == $user_id && !user_can($user_id, 'edit_others_posts')) {
            
            // Find the latest completed review request for this post
            $latest_review_query = new WP_Query([
                'post_type'      => 'review_request',
                'posts_per_page' => 1,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'meta_query'     => [['key' => '_original_post_id', 'value' => $post_id]],
                'post_status'    => 'completed' // Only check completed reviews
            ]);

            if ($latest_review_query->have_posts()) {
                $decision = get_post_meta($latest_review_query->posts[0]->ID, '_fact_check_decision', true);
                
                // If the decision was 'approved', deny the 'edit_post' capability
                if ($decision === 'approved') {
                    $allcaps['edit_post'] = false;
                }
            }
        }
    }
    return $allcaps;
}
add_filter('user_has_cap', 'fcd_prevent_editing_approved_posts', 10, 3);



// --- *** NEW/IMPROVED: TRASH PREVENTION & SYNCHRONIZATION LOGIC *** ---

/**
 * Prevents a post from being trashed if it's assigned or already reviewed.
 */
function fcd_prevent_trashing_fact_checked_posts($check, $post) {
    if ($post->post_type !== 'post') {
        return $check;
    }

    $review_request_id = fcd_get_associated_review_request_id($post->ID);
    if (!$review_request_id) {
        return $check;
    }

    $assigned_checker = get_post_meta($review_request_id, '_assigned_fact_checker', true);
    $decision = get_post_meta($review_request_id, '_fact_check_decision', true);

    $is_assigned = !empty($assigned_checker);
    $is_reviewed = in_array($decision, ['approved', 'revision']);

    if ($is_assigned || $is_reviewed) {
        $reason = $is_assigned ? 'it has been assigned to a fact-checker' : 'it has been reviewed';
        wp_die('This post cannot be moved to the trash because ' . $reason . '.');
    }

    return $check;
}
add_action('pre_trash_post', 'fcd_prevent_trashing_fact_checked_posts', 10, 2);

/**
 * Helper function to find a review request via a direct DB query for reliability.
 */
function fcd_get_associated_review_request_id($original_post_id) {
    global $wpdb;
    $review_request_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d",
        '_original_post_id',
        $original_post_id
    ));
    // Additional check to ensure the found post is actually a review request and not trashed
    if ($review_request_id && 'review_request' === get_post_type($review_request_id)) {
        return (int) $review_request_id;
    }
    return null;
}

/**
 * When an original post is trashed, trash the associated review request.
 */
function fcd_sync_trash_review_request($post_id) {
    if (get_post_type($post_id) !== 'post') return;
    
    $review_request_id = fcd_get_associated_review_request_id($post_id);
    if ($review_request_id && get_post_status($review_request_id) !== 'trash') {
        wp_trash_post($review_request_id);
    }
}
add_action('wp_trash_post', 'fcd_sync_trash_review_request');

/**
 * When an original post is restored from trash, restore the associated review request.
 */
function fcd_sync_untrash_review_request($post_id) {
    if (get_post_type($post_id) !== 'post') return;

    // We must query the DB directly again, as standard functions may not find trashed posts.
    global $wpdb;
    $review_request_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = %d AND p.post_status = 'trash'",
        '_original_post_id',
        $post_id
    ));

    if ($review_request_id) {
        wp_untrash_post($review_request_id);
    }
}
add_action('untrash_post', 'fcd_sync_untrash_review_request');

/**
 * When an original post is permanently deleted, delete the associated review request.
 */
function fcd_sync_delete_review_request($post_id) {
    if (get_post_type($post_id) !== 'post') return;
    $review_request_id = fcd_get_associated_review_request_id($post_id);
    if ($review_request_id) {
        wp_delete_post($review_request_id, true); // Force delete
    }
}
add_action('before_delete_post', 'fcd_sync_delete_review_request');


// --- MODIFIED: THE SUBMISSION HANDLER ---
function fcd_handle_submit_review() {
    // Security and permission checks
    if (!isset($_GET['post_id']) || !current_user_can('submit_review_request')) {
        wp_die('You are not allowed to do this.');
    }
    $original_post_id = intval($_GET['post_id']);
    check_admin_referer('fcd_submit_review_' . $original_post_id);
    $original_post = get_post($original_post_id);
    if (!$original_post) {
        wp_die('Original post not found.');
    }

    // Check for an existing review request that was marked for revision
    $existing_review_query = new WP_Query([
        'post_type'      => 'review_request',
        'posts_per_page' => 1,
        'post_status'    => 'completed', // It must be completed...
        'meta_query'     => [
            'relation' => 'AND',
            [
                'key'   => '_original_post_id',
                'value' => $original_post_id,
            ],
            [
                'key'   => '_fact_check_decision',
                'value' => 'revision', // ...and marked for revision
            ],
        ],
    ]);

    if ($existing_review_query->have_posts()) {
        // --- A 'revision' request exists, so we reactivate it ---
        $review_request_id = $existing_review_query->posts[0]->ID;

        // Reset the status to 'pending' to put it back in the queue
        wp_update_post([
            'ID'          => $review_request_id,
            'post_status' => 'pending',
        ]);

        // Clear out the old decision and comment to reset its state
        delete_post_meta($review_request_id, '_fact_check_decision');
        delete_post_meta($review_request_id, '_fact_check_comment');
        delete_post_meta($review_request_id, 'review_end_time');
        
        // Maybe remove assignment? Optional, but good for fairness.
        // delete_post_meta($review_request_id, '_assigned_fact_checker');

    } else {
        // --- No 'revision' request exists, so create a new one ---
        $review_request_id = wp_insert_post([
            'post_title'    => $original_post->post_title,
            'post_content'  => 'Please fact-check this post.',
            'post_status'   => 'pending',
            'post_type'     => 'review_request',
            'post_author'   => get_current_user_id()
        ]);

        if ($review_request_id) {
            update_post_meta($review_request_id, '_original_post_id', $original_post_id);
        } else {
            wp_die('Failed to create the review request.');
        }
    }

    // Redirect with success message regardless of the path taken
    wp_redirect(admin_url('edit.php?post_type=post&fcd_message=review_submitted'));
    exit;
}
add_action('admin_post_fcd_submit_review', 'fcd_handle_submit_review');


// Track review start and completion times
add_action('wp_ajax_fcd_start_review', function() {
    if (!current_user_can('fact_checker')) wp_send_json_error('Not allowed');
    $post_id = intval($_POST['post_id']);
    update_post_meta($post_id, 'review_start_time', current_time('timestamp'));
    wp_update_post(['ID' => $post_id, 'post_status' => 'in_progress']);
    wp_send_json_success('Review started');
});

add_action('save_post_review_request', function($post_id, $post, $update) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if ($post->post_status === 'publish' && !get_post_meta($post_id, 'review_end_time', true)) {
        update_post_meta($post_id, 'review_end_time', current_time('timestamp'));
        if (get_post_status($post_id) !== 'completed') wp_update_post(['ID' => $post_id, 'post_status' => 'completed']);
    }
}, 10, 3);

// Redirect Fact Checker to custom dashboard
add_action('admin_init', function() {
    if (current_user_can('fact_checker') && is_admin() && !defined('DOING_AJAX')) {
        $screen = get_current_screen();
        if ($screen && $screen->id === 'dashboard') {
            wp_redirect(admin_url('admin.php?page=fact_checker_dashboard'));
            exit;
        }
    }
});

// Add custom menu for Fact Checker dashboard
add_action('admin_menu', function() {
    if (current_user_can('fact_checker')) {
        remove_menu_page('index.php');
        remove_menu_page('edit.php');
        remove_menu_page('edit-comments.php');
        remove_menu_page('tools.php');
        remove_menu_page('upload.php');

        add_menu_page('Fact Checker Dashboard', 'Fact Checker', 'read', 'fact_checker_dashboard', 'fcd_render_dashboard', 'dashicons-visibility', 2);
        add_submenu_page('fact_checker_dashboard', 'Dashboard', 'Dashboard', 'read', 'fact_checker_dashboard', 'fcd_render_dashboard');
        add_submenu_page('fact_checker_dashboard', 'Review Requests', 'Review Requests', 'read', 'fact_checker_review_requests', 'fcd_render_review_requests');
        add_submenu_page('fact_checker_dashboard', 'Fact-Check History', 'Fact-Check History', 'read', 'fact_check_history', 'fcd_render_fact_check_history');
        add_submenu_page('fact_checker_dashboard', 'Performance Metrics', 'Performance Metrics', 'read', 'fact_checker_performance', 'fcd_render_performance_matrix');
    }
});

// Hide "Add New" buttons and add styles
add_action('admin_head', function() {
    if (current_user_can('fact_checker')) {
        echo '<style>.page-title-action, .wrap .add-new-h2 { display: none !important; }</style>';
    }
    echo '<style>.fcd-view-comment-trigger{text-decoration:none;vertical-align:middle;display:inline-block;margin-left:5px}.fcd-view-comment-trigger .dashicons{font-size:18px;color:#0073aa;transition:color .2s ease-in-out}.fcd-view-comment-trigger:hover .dashicons{color:#00a0d2}.fcd-view-comment-table-link{text-decoration:none;font-size:11px;color:#0073aa}</style>';
});

// --- NEW: REMOVE ADMIN BAR ITEMS FOR FACT CHECKER ---
add_action('admin_bar_menu', 'fcd_remove_admin_bar_items', 999);
function fcd_remove_admin_bar_items($wp_admin_bar) {
    if (current_user_can('fact_checker')) {
        $wp_admin_bar->remove_node('new-content'); // Removes the "+ New" menu
        $wp_admin_bar->remove_node('comments');    // Removes the comments icon
    }
}


// --- METABOX FOR AUTHOR REFERENCES ---
function fcd_add_references_metabox() {
    add_meta_box('fcd_references_metabox', 'Notes for Fact-Checker', 'fcd_render_references_metabox', 'post', 'side');
}
add_action('add_meta_boxes', 'fcd_add_references_metabox');

function fcd_render_references_metabox($post) {
    wp_nonce_field('fcd_save_references', 'fcd_references_nonce');
    $references = get_post_meta($post->ID, '_fcd_reference_links', true);
    $notes = get_post_meta($post->ID, '_fcd_author_notes', true);
    $image_id = get_post_meta($post->ID, '_fcd_author_image_id', true);
    $image_url = $image_id ? wp_get_attachment_url($image_id) : '';
    ?>
    <p><strong>Author Notes:</strong></p>
    <textarea style="width:100%; height: 100px;" id="fcd_author_notes" name="fcd_author_notes"><?php echo esc_textarea($notes); ?></textarea>
    <p class="description">Add any notes for the fact-checker here.</p>
    <hr>
    <p><strong>Reference Image:</strong></p>
    <div id="fcd_image_preview" style="margin-bottom:10px;"><?php if ($image_url): ?><img src="<?php echo esc_url($image_url); ?>" style="max-width:100%;height:auto;"><?php endif; ?></div>
    <input type="hidden" name="fcd_author_image_id" id="fcd_author_image_id" value="<?php echo esc_attr($image_id); ?>" />
    <button type="button" class="button" id="fcd_upload_image_button">Upload/Select Image</button>
    <button type="button" class="button" id="fcd_remove_image_button" style="<?php echo $image_id ? '' : 'display:none;'; ?>">Remove Image</button>
    <hr>
    <p><strong>Reference Links:</strong></p>
    <textarea style="width:100%; height: 150px;" id="fcd_reference_links" name="fcd_reference_links"><?php echo esc_textarea($references); ?></textarea>
    <p class="description">Place each link on a new line.</p>
    <script>
    jQuery(document).ready(function($){
        if(typeof wp.media === 'undefined') return;
        var mediaUploader;
        $('#fcd_upload_image_button').click(function(e){
            e.preventDefault();
            if(mediaUploader){ mediaUploader.open(); return; }
            mediaUploader = wp.media.frames.file_frame = wp.media({ title: 'Choose Image', button: { text: 'Choose Image' }, multiple: false });
            mediaUploader.on('select', function(){
                var attachment = mediaUploader.state().get('selection').first().toJSON();
                $('#fcd_author_image_id').val(attachment.id);
                $('#fcd_image_preview').html('<img src="'+attachment.url+'" style="max-width:100%;height:auto;">');
                $('#fcd_remove_image_button').show();
            });
            mediaUploader.open();
        });
        $('#fcd_remove_image_button').click(function(e){
            e.preventDefault();
            $('#fcd_author_image_id').val('');
            $('#fcd_image_preview').html('');
            $(this).hide();
        });
    });
    </script>
    <?php
}

function fcd_save_references_metabox_data($post_id) {
    if (!isset($_POST['fcd_references_nonce']) || !wp_verify_nonce($_POST['fcd_references_nonce'], 'fcd_save_references')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (isset($_POST['post_type']) && 'post' == $_POST['post_type'] && !current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['fcd_reference_links'])) update_post_meta($post_id, '_fcd_reference_links', sanitize_textarea_field($_POST['fcd_reference_links']));
    if (isset($_POST['fcd_author_notes'])) update_post_meta($post_id, '_fcd_author_notes', sanitize_textarea_field($_POST['fcd_author_notes']));
    if (isset($_POST['fcd_author_image_id'])) update_post_meta($post_id, '_fcd_author_image_id', sanitize_text_field($_POST['fcd_author_image_id']));
}
add_action('save_post', 'fcd_save_references_metabox_data');

function fcd_enqueue_media_uploader($hook) {
    if ('post.php' != $hook && 'post-new.php' != $hook) return;
    wp_enqueue_media();
}
add_action('admin_enqueue_scripts', 'fcd_enqueue_media_uploader');

// Render custom dashboard
function fcd_render_dashboard() {
    ?>
    <div class="wrap">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h1>Fact Checker Dashboard</h1>
            <div>
                <a href="<?php echo admin_url('admin.php?page=fact_checker_review_requests'); ?>" class="button button-primary" style="margin-right: 10px;">Review Requests</a>
                <a href="<?php echo admin_url('admin.php?page=fact_check_history'); ?>" class="button" style="margin-right: 10px;">Fact-Check History</a>
                <button class="button learn-more-btn" onclick="FCDLearnMoreModal.show()">Learn more</button>
            </div>
        </div>
        
        <div class="fcd-metrics-grid">
            <div class="fcd-top-cards">
                <div class="fcd-card fcd-card--pending">
                    <div class="fcd-card-inner">
                        <div class="fcd-card-header">
                        <span class="dashicons dashicons-clock fcd-card-icon" aria-hidden="true"></span>
                        <h2 class="fcd-card-title">Pending Reviews</h2>
                        </div>
                        <?php
                            $pending_count   = fcd_get_pending_reviews_count();
                            $pending_link    = admin_url('admin.php?page=fact_checker_review_requests&status=pending');
                            $top_review      = fcd_get_top_pending_review();
                        ?>
                        <?php if ($top_review): ?>
                            <div class="fcd-top-review">
                                <table class="widefat fixed" style="margin-bottom: 10px; margin-top: 10px;">
                                    <thead>
                                        <tr>
                                            <th>Title</th>
                                            <th>Author</th>
                                            <th>Submitted</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong><?php echo esc_html($top_review->post_title); ?></strong></td>
                                            <td>
                                                <?php 
                                                    $author = get_userdata($top_review->post_author);
                                                    echo esc_html($author ? $author->display_name : 'Unknown Author');
                                                ?>
                                            </td>
                                            <td><?php echo esc_html(get_the_date('', $top_review)); ?></td>
                                            <td>
                                                <a href="<?php echo get_permalink(get_post_meta($top_review->ID, '_original_post_id', true)); ?>" class="button button-small" target="_blank" rel="noopener noreferrer">View Post</a>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="fcd-card-desc">No pending reviews at this time.</p>
                        <?php endif; ?>
                        <div class="fcd-card-footer">
                            <p class="fcd-card-link"><a href="<?php echo esc_url($pending_link); ?>"><?php echo intval($pending_count); ?> pending</a></p>
                        </div>
                    </div>
                </div>

                <div class="fcd-card">
                    <div class="fcd-card-inner">
                        <div class="fcd-card-header">
                        <span class="dashicons dashicons-backup fcd-card-icon" aria-hidden="true"></span>
                        <h2 class="fcd-card-title">Latest Review</h2>
                        </div>
                        <div class="fcd-top-review">
                            <table class="widefat fixed">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Decision</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $recent_reviews = fcd_get_recent_reviews();
                                    if (!empty($recent_reviews)) {
                                        $latest_review = $recent_reviews[0]; // Get only the first (most recent) review
                                    ?>
                                        <tr>
                                            <td><strong><?php echo esc_html($latest_review['title']); ?></strong></td>
                                            <td>
                                                <?php if ($latest_review['decision'] === 'Approved'): ?>
                                                    <strong style="color: #28a745;">✓ Approved</strong>
                                                <?php elseif ($latest_review['decision'] === 'Rejected'): ?>
                                                    <strong style="color: #dc3232;">✗ Rejected</strong>
                                                <?php elseif ($latest_review['decision'] === 'Revision'): ?>
                                                    <strong style="color: #ffb900;">⚠ For Revision</strong>
                                                <?php else: ?>
                                                    <?php echo esc_html($latest_review['decision']); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo esc_html($latest_review['date']); ?></td>
                                        </tr>
                                    <?php 
                                    } else {
                                    ?>
                                        <tr>
                                            <td colspan="3" style="text-align: center; color: #666;">No reviews available</td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="fcd-card-footer">
                            <p class="fcd-card-link"><a href="<?php echo admin_url('admin.php?page=fact_check_history'); ?>">View full review history</a></p>
                        </div>
                    </div>
                </div>

                <div class="fcd-card">
                    <div class="fcd-card-inner">
                        <div id="fcd-performance" class="fcd-card-header">
                        <span class="dashicons dashicons-chart-bar fcd-card-icon" aria-hidden="true"></span>
                        <h2 class="fcd-card-title">Performance Metrics</h2>
                        </div>
                        <?php
                        $avg_time = fcd_get_average_review_time();
                        if ($avg_time > 0) {
                            echo '<div class="fcd-completion-time">';
                            echo '<div class="fcd-time-value">' . esc_html($avg_time) . '</div>';
                            echo '<div class="fcd-time-label">hours average</div>';
                            echo '<div class="fcd-time-description">Average Completion Time</div>';
                            echo '</div>';
                        } else {
                            echo '<div class="fcd-no-data">';
                            echo '<span class="dashicons dashicons-clock" style="font-size: 32px; color: #ccc; margin-bottom: 10px;"></span>';
                            echo '<p>No completion time data available</p>';
                            echo '</div>';
                        }
                        ?>
                        <div class="fcd-card-footer">
                            <p class="fcd-card-link"><a href="<?php echo admin_url('admin.php?page=fact_checker_performance'); ?>">View performance metrics</a></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="fcd-charts-section">
                <div class="fcd-card fcd-card--charts">
                    <div class="fcd-card-inner">
                        <div class="fcd-card-header">
                            <span class="dashicons dashicons-chart-pie fcd-card-icon" aria-hidden="true"></span>
                            <h2 class="fcd-card-title">Review Insights</h2>
                        </div>
                        <p class="fcd-card-desc">Overview of request statuses and decision outcomes.</p>
                        <div class="fcd-charts-grid">
                            <div class="fcd-chart-box">
                                <canvas id="fcd-status-chart" width="300" height="300"></canvas>
                                <div class="fcd-chart-label">Request Status</div>
                            </div>
                            <div class="fcd-chart-box">
                                <canvas id="fcd-decision-chart" width="300" height="300"></canvas>
                                <div class="fcd-chart-label">Decisions</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <style>
            /* Fact Checker Dashboard cards */
            .fcd-metrics-grid { display: flex; flex-direction: column; gap: 20px; }
            .fcd-top-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; flex-grow: 1; width: 100%; }
            .fcd-charts-section { width: 100%; }
            .fcd-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; box-shadow: 0 1px 1px rgba(0,0,0,0.04); display: flex; }
            .fcd-card .fcd-card-inner { padding: 16px; display: flex; flex-direction: column; flex: 1; }
            .fcd-card-header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
            .fcd-card-title { margin: 0; font-size: 18px; color: #1d2327; }
            .fcd-card-icon { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 4px; background: #1d2327; color: #fff; font-size: 16px; }
            .fcd-card-desc { margin: 4px 0 10px; color: #50575e; font-size: 12px; margin-left: 38px; }
            .fcd-card-stat { margin: 0 0 6px; margin-left: 38px; font-size: 13px; color: #1d2327; }
            .fcd-card-link { margin: 0 0 10px; margin-left: 38px; font-size: 12px; }
            .fcd-card-link a { color: #2271b1; text-decoration: none; }
            .fcd-card-link a:hover { color: #135e96; text-decoration: underline; }
            .fcd-card-footer { margin-top: auto; padding-top: 10px; border-top: 1px solid #e2e4e7; }
            .fcd-card-footer .fcd-card-link { margin: 0 0 0 38px; }
            /* Charts Card */
            .fcd-card--charts .fcd-card-inner { }
            .fcd-charts-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; align-items: center; }
            .fcd-chart-box { background: #fafafa; border: 1px solid #e2e4e7; border-radius: 6px; padding: 10px; display: flex; flex-direction: column; }
            .fcd-chart-box canvas { width: 100% !important; height: 380px !important; }
            .fcd-chart-label { text-align: center; font-size: 12px; color: #50575e; margin-top: 8px; }
            
            /* Completion Time Styles - Width only adjustments */
            .fcd-completion-time {
                text-align: center;
                padding: 0;
                margin: 0;
                width: 100%;
            }
            .fcd-time-value {
                font-size: 32px;
                font-weight: 700;
                color: #0073aa;
                line-height: 1;
                margin-bottom: 2px;
            }
            .fcd-time-label {
                font-size: 12px;
                color: #666;
                margin-bottom: 4px;
                font-weight: 500;
            }
            .fcd-time-description {
                font-size: 11px;
                color: #888;
                text-transform: uppercase;
                letter-spacing: 0.3px;
            }
            .fcd-no-data {
                text-align: center;
                padding: 15px 0;
                color: #999;
                width: 100%;
            }
            .fcd-no-data p {
                margin: 0;
                font-size: 13px;
            }
            
            .fcd-pending-link { display: inline-flex; align-items: baseline; gap: 10px; text-decoration: none; color: #0073aa; }
            .fcd-pending-link:hover { color: #135e96; text-decoration: underline; }
            .fcd-pending-count { font-size: 48px; font-weight: 800; color: #1d2327; line-height: 1; }
            .fcd-pending-label { font-size: 12px; color: #50575e; text-transform: uppercase; letter-spacing: .4px; }
            
            /* Table styles for fcd-top-review */
            .fcd-top-review table.widefat.fixed {
                border: none !important;
                margin-bottom: 10px;
                margin-top: 10px;
            }
            .fcd-top-review table.widefat.fixed th {
                color: #000 !important;
                border: none !important;
            }
            .fcd-top-review table.widefat.fixed td {
                border: none !important;
            }
            
            .learn-more-btn {
                background: #f0f0f1;
                border-color: #8c8f94;
                color: #2c3338;
                transition: all 0.3s ease;
            }
            
            .learn-more-btn:hover,
            .learn-more-btn:focus {
                background: #e0e0e1;
                border-color: #6c757d;
                transform: translateY(-1px);
                box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            }
            
            .learn-more-btn:active {
                transform: translateY(0);
                box-shadow: none;
            }

            /* Modal Styles */
            .fcd-learn-more-modal {
                display: none;
                position: fixed;
                z-index: 10000;
                left: 0;
                top: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(0,0,0,0.7);
                backdrop-filter: blur(3px);
            }

            .fcd-learn-more-modal-content {
                background-color: #fff;
                margin: 5% auto;
                padding: 0;
                border: 1px solid #d1d5db; /* lighter border */
                width: 80%;
                max-width: 600px;
                border-radius: 12px; /* more rounded corners */
                box-shadow: 0 8px 24px rgba(0,0,0,0.15); /* softer shadow */
                max-height: 80vh;
                overflow-y: auto;
                display: flex;
                flex-direction: column;
            }

            .fcd-learn-more-modal-header {
                background: #f9fafb; /* light gray background */
                color: #111827; /* dark text */
                padding: 20px 24px;
                border-top-left-radius: 12px;
                border-top-right-radius: 12px;
                display: flex;
                justify-content: space-between;
                align-items: center;
                font-weight: 600;
                font-size: 20px;
                box-shadow: 0 1px 0 #e5e7eb; /* subtle bottom border */
            }

            .fcd-learn-more-modal-header h3 {
                margin: 0;
                font-weight: 600;
                font-size: 20px;
            }

            .fcd-learn-more-modal-close {
                background: none;
                border: none;
                color: #6b7280; /* gray */
                font-size: 28px;
                font-weight: bold;
                cursor: pointer;
                line-height: 1;
                transition: color 0.2s ease;
            }

            .fcd-learn-more-modal-close:hover,
            .fcd-learn-more-modal-close:focus {
                color: #111827; /* dark on hover */
                text-decoration: none;
            }

            .fcd-learn-more-modal-body {
                padding: 0px 24px;
                line-height: 1.6;
                flex: 1;
                overflow-y: auto;
                color: #374151; /* medium gray text */
            }

            .fcd-learn-more-modal-body h4 {
                color: #111827;
                margin-top: 24px;
                margin-bottom: 12px;
                border-bottom: 2px solid #3b82f6; /* blue border */
                padding-bottom: 6px;
                font-weight: 600;
            }

            .fcd-learn-more-modal-body p {
                margin-bottom: 16px;
                color: #4b5563; /* gray */
            }

            .fcd-learn-more-modal-body ul {
                margin-bottom: 16px;
                padding-left: 24px;
            }

            .fcd-learn-more-modal-body li {
                margin-bottom: 10px;
                color: #4b5563;
            }

            .fcd-learn-more-modal-footer {
                padding: 20px 24px;
                background: #f9fafb;
                border-top: 1px solid #e5e7eb;
                border-bottom-left-radius: 12px;
                border-bottom-right-radius: 12px;
                text-align: center;
            }

            @media (max-width: 768px) {
                .fcd-learn-more-modal-content {
                    width: 95%;
                    margin: 10% auto;
                }
                
                .fcd-learn-more-modal-body {
                    padding: 20px;
                }
            }
        </style>

        <!-- Learn More Modal -->
        <div id="fcdLearnMoreModal" class="fcd-learn-more-modal">
            <div class="fcd-learn-more-modal-content">
                <div class="fcd-learn-more-modal-header">
                    <h3>About Fact Checker Role</h3>
                    <button class="fcd-learn-more-modal-close">&times;</button>
                </div>
                <div class="fcd-learn-more-modal-body">
                    <h4>What is a Fact Checker?</h4>
                    <p>A Fact Checker is a specialized role in the content review process responsible for verifying the accuracy, credibility, and factual correctness of published content. Fact Checkers ensure that all information presented to readers meets high standards of truthfulness and reliability.</p>

                    <h4>Key Responsibilities</h4>
                    <ul>
                        <li>Review and verify factual claims in submitted articles</li>
                        <li>Check references and source credibility</li>
                        <li>Identify potential misinformation or inaccuracies</li>
                        <li>Provide constructive feedback to authors</li>
                        <li>Make informed decisions on content approval</li>
                        <li>Maintain consistency in fact-checking standards</li>
                    </ul>

                    <h4>Available Actions</h4>
                    <ul>
                        <li><strong>Review Requests:</strong> Access pending articles waiting for fact-checking</li>
                        <li><strong>Fact-Check History:</strong> View your past review decisions and performance</li>
                        <li><strong>Dashboard:</strong> Monitor your current workload and statistics</li>
                    </ul>

                    <h4>Decision Options</h4>
                    <ul>
                        <li><strong style="color: #28a745;">✓ Approved:</strong> Content is accurate and ready for publication</li>
                        <li><strong style="color: #dc3232;">✗ Rejected:</strong> Content contains significant inaccuracies</li>
                        <li><strong style="color: #ffb900;">⚠ For Revision:</strong> Content needs corrections before approval</li>
                    </ul>

                    <h4>Performance Metrics</h4>
                    <p>Your dashboard displays key metrics including pending reviews, average completion time, and recent activity to help you track your efficiency and effectiveness as a Fact Checker.</p>
                </div>
                <div class="fcd-learn-more-modal-footer">
                    <p><strong>Need Help?</strong> Contact your administrator for additional support or training.</p>
                </div>
            </div>
        </div>

        <script>
            // Learn More Modal functionality
            var FCDLearnMoreModal = {
                show: function() {
                    document.getElementById('fcdLearnMoreModal').style.display = 'block';
                    document.body.style.overflow = 'hidden';
                },
                hide: function() {
                    document.getElementById('fcdLearnMoreModal').style.display = 'none';
                    document.body.style.overflow = 'auto';
                }
            };

            // Close modal when clicking on X button
            document.querySelector('.fcd-learn-more-modal-close').addEventListener('click', function() {
                FCDLearnMoreModal.hide();
            });

            // Close modal when clicking outside the content
            document.getElementById('fcdLearnMoreModal').addEventListener('click', function(event) {
                if (event.target === this) {
                    FCDLearnMoreModal.hide();
                }
            });

            // Close modal with Escape key
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    FCDLearnMoreModal.hide();
                }
            });
        </script>
        <?php
            $status_counts = fcd_get_review_status_counts();
            $decision_counts = fcd_get_decision_counts();
            $status_labels = ['Pending','In Progress','Completed'];
            $status_data = [ $status_counts['pending'], $status_counts['in_progress'], $status_counts['completed'] ];
            $decision_labels = ['Approved','Rejected','For Revision'];
            $decision_data = [ $decision_counts['approved'], $decision_counts['rejected'], $decision_counts['revision'] ];
        ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                try {
                    var statusCanvas = document.getElementById('fcd-status-chart');
                    var decisionCanvas = document.getElementById('fcd-decision-chart');
                    if (statusCanvas && decisionCanvas && window.Chart) {
                        var statusCtx = statusCanvas.getContext('2d');
                        var decisionCtx = decisionCanvas.getContext('2d');

                        new Chart(statusCtx, {
                            type: 'doughnut',
                            data: {
                                labels: <?php echo wp_json_encode($status_labels); ?>,
                                datasets: [{
                                    data: <?php echo wp_json_encode($status_data); ?>,
                                    backgroundColor: ['#ffb900','#72aee6','#46b450'],
                                    borderWidth: 0
                                }]
                            },
                            options: {
                                plugins: {
                                    legend: { position: 'bottom' }
                                },
                                responsive: true,
                                maintainAspectRatio: false
                            }
                        });

                        new Chart(decisionCtx, {
                            type: 'doughnut',
                            data: {
                                labels: <?php echo wp_json_encode($decision_labels); ?>,
                                datasets: [{
                                    data: <?php echo wp_json_encode($decision_data); ?>,
                                    backgroundColor: ['#46b450','#dc3232','#ffb900'],
                                    borderWidth: 0
                                }]
                            },
                            options: {
                                plugins: {
                                    legend: { position: 'bottom' }
                                },
                                responsive: true,
                                maintainAspectRatio: false
                            }
                        });
                    }
                } catch(e) {
                    console.error('Chart init error', e);
                }
            });
        </script>
    </div>
    <?php
}

// Performance Matrix page renderer
function fcd_render_performance_matrix() {
    $current_user_id = get_current_user_id();
    $all_status = fcd_get_review_status_counts();
    $my_status = fcd_get_status_counts_for_user($current_user_id);

    $all_decisions = fcd_get_decision_counts();
    $my_decisions = fcd_get_decision_counts_for_user($current_user_id);

    $all_avg = fcd_get_average_review_time_overall();
    $my_avg = fcd_get_average_review_time_for_user($current_user_id);
    ?>
    <div class="wrap">
        <h1>Performance Metrics</h1>
        <p class="description">Overview of your review performance versus overall activity.</p>

        <div class="fcd-perf-grid">
            <div class="card">
                <h2>Average Completion Time</h2>
                <p class="chart-description">Time taken to complete reviews compared to the overall average (in minutes)</p>
                <div class="chart-container">
                    <canvas id="fcd-avg-bar"></canvas>
                </div>
            </div>
            <div class="card">
                <h2>Status Chart</h2>
                <p class="chart-description">Current status distribution of your reviews versus overall activity</p>
                <div class="chart-container">
                    <canvas id="fcd-status-bar"></canvas>
                </div>
            </div>
            <div class="card">
                <h2>Decisions Chart</h2>
                <p class="chart-description">Distribution of review decisions comparing your performance to overall metrics</p>
                <div class="chart-container">
                    <canvas id="fcd-decisions-bar"></canvas>
                </div>
            </div>
        </div>
    </div>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            width: 100%;
            height: 100%;
            overflow-x: hidden;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            background-color: #f6f7f7;
            color: #1d2327;
        }

        .wrap {
            width: 100%;
            min-height: 100vh;
            padding: 20px;
            margin: 0;
            position: relative;
        }

        h1 {
            font-size: 24px;
            margin-bottom: 8px;
            color: #1d2327;
        }

        .description {
            color: #646970;
            margin-bottom: 20px;
            font-size: 14px;
        }

        /* Main performance grid layout - truly full width */
        .fcd-perf-grid { 
            display: grid; 
            grid-template-columns: repeat(3, 1fr); 
            gap: 20px; 
            width: calc(100vw - 500px);
            margin-left: calc(-20px);
            margin-right: calc(-20px);
            padding: 0 20px;
        }
        
        .card { 
            background: #fff; 
            padding: 20px; 
            border: 1px solid #dcdcde; 
            border-radius: 6px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.06);
            display: flex;
            flex-direction: column;
            min-height: 400px;
            min-width: 550px;
        }
        
        .card h2 { 
            margin-top: 0; 
            margin-bottom: 8px;
            font-size: 16px;
            color: #1d2327;
            font-weight: 600;
        }

            .chart-description {
                color: #646970;
                font-size: 12px;
                margin-bottom: 16px;
                line-height: 1.4;
                padding-bottom: 10px;
                border-bottom: 1px solid #f0f0f1;
            }
            
            .chart-container {
                flex: 1;
                min-height: 300px;
                position: relative;
            }
            
            .chart-container canvas {
                width: 100% !important;
                height: 100% !important;
            }
    
    </style>

            <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
            <script>
                (function(){
                    const statusLabels = ['Pending','In Progress','Completed'];
                    const myStatus = [<?php echo intval($my_status['pending']); ?>, <?php echo intval($my_status['in_progress']); ?>, <?php echo intval($my_status['completed']); ?>];
                    const allStatus = [<?php echo intval($all_status['pending']); ?>, <?php echo intval($all_status['in_progress']); ?>, <?php echo intval($all_status['completed']); ?>];

                    const decisionLabels = ['Approved','Rejected','For Revision'];
                    const myDecisions = [<?php echo intval($my_decisions['approved']); ?>, <?php echo intval($my_decisions['rejected']); ?>, <?php echo intval($my_decisions['revision']); ?>];
                    const allDecisions = [<?php echo intval($all_decisions['approved']); ?>, <?php echo intval($all_decisions['rejected']); ?>, <?php echo intval($all_decisions['revision']); ?>];

                    const statusCtx = document.getElementById('fcd-status-bar').getContext('2d');
                    new Chart(statusCtx, {
                        type: 'bar',
                        data: {
                            labels: statusLabels,
                            datasets: [
                                { label: 'Mine', data: myStatus, backgroundColor: '#72aee6' },
                                { label: 'Overall', data: allStatus, backgroundColor: '#1d2327' }
                            ]
                        },
                        options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, precision: 0 } } }
                    });

                    const decisionsCtx = document.getElementById('fcd-decisions-bar').getContext('2d');
                    new Chart(decisionsCtx, {
                        type: 'bar',
                        data: {
                            labels: decisionLabels,
                            datasets: [
                                { label: 'Mine', data: myDecisions, backgroundColor: '#46b450' },
                                { label: 'Overall', data: allDecisions, backgroundColor: '#dc3232' }
                            ]
                        },
                        options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, precision: 0 } } }
                    });

                    // Average completion time bar chart
                    const avgEl = document.getElementById('fcd-avg-bar');
                    if (avgEl) {
                        const avgCtx = avgEl.getContext('2d');
                        new Chart(avgCtx, {
                            type: 'bar',
                            data: {
                                labels: ['Mine','Overall'],
                                datasets: [{
                                    label: 'Avg Hours',
                                    data: [<?php echo esc_js($my_avg); ?>, <?php echo esc_js($all_avg); ?>],
                                    backgroundColor: ['#46b450','#1d2327']
                                }]
                            },
                            options: {
                                responsive: true,
                                plugins: { legend: { display: false } },
                                scales: { y: { beginAtZero: true } }
                            }
                        });
                    }
                })();
            </script>
    </div>
    <?php
}

// Learn More page renderer
function fcd_render_learn_more_page() {
    ?>
    <div class="wrap">
        <h1>Learn More</h1>
        <div class="card" style="max-width: 1200px;">
            <h2>About Fact Checker Role</h2>
            <p>A Fact Checker is a specialized role in the content review process responsible for verifying the accuracy, credibility, and factual correctness of published content. Fact Checkers ensure that all information presented to readers meets high standards of truthfulness and reliability.</p>

            <h2>Key Responsibilities</h2>
            <ul>
                <li>Review and verify factual claims in submitted articles</li>
                <li>Check references and source credibility</li>
                <li>Identify potential misinformation or inaccuracies</li>
                <li>Provide constructive feedback to authors</li>
                <li>Make informed decisions on content approval</li>
                <li>Maintain consistency in fact-checking standards</li>
            </ul>

            <h2>Available Actions</h2>
            <ul>
                <li><strong>Review Requests:</strong> Access pending articles waiting for fact-checking</li>
                <li><strong>Fact-Check History:</strong> View past review decisions and performance</li>
                <li><strong>Dashboard:</strong> Monitor current workload and metrics</li>
            </ul>

            <h2>Decision Options</h2>
            <ul>
                <li><strong style="color: #28a745;">Approved:</strong> Content is accurate and ready for publication</li>
                <li><strong style="color: #dc3232;">Rejected:</strong> Content contains significant inaccuracies</li>
                <li><strong style="color: #ffb900;">For Revision:</strong> Content needs corrections before approval</li>
            </ul>

            <h2>Performance Metrics</h2>
            <p>Your dashboard displays key metrics including pending reviews, average completion time, and recent activity to help you track efficiency and effectiveness as a Fact Checker.</p>
        </div>
    </div>
    <?php
}

// Helper functions
function fcd_get_pending_reviews_count() {
    $pending_posts = get_posts(array(
        'post_status' => 'pending',
        'post_type'   => 'review_request',
        'numberposts' => -1
    ));
    return count($pending_posts);
}

// Helper function to get the top pending review
function fcd_get_top_pending_review() {
    $pending_reviews = get_posts(array(
        'post_status' => 'pending',
        'post_type'   => 'review_request',
        'numberposts' => 1,
        'orderby'     => 'date',
        'order'       => 'DESC'
    ));
    
    if (!empty($pending_reviews)) {
        return $pending_reviews[0];
    }
    
    return null;
}

function fcd_get_recent_reviews() {
    $recent_posts = get_posts(array(
        'post_status' => ['publish', 'completed'],
        'post_type'   => 'review_request',
        'numberposts' => 5,
        'orderby' => 'modified',
        'order' => 'DESC',
        'meta_query' => array(
            array(
                'key' => '_assigned_fact_checker',
                'value' => get_current_user_id(),
                'compare' => '='
            )
        )
    ));
    $history = [];
    foreach ($recent_posts as $post) {
        $decision = get_post_meta($post->ID, '_fact_check_decision', true);
        $history[] = array(
            'title' => $post->post_title,
            'decision' => $decision ? ucfirst($decision) : 'N/A',
            'date' => get_the_modified_date('', $post),
            'post_id' => $post->ID
        );
    }
    return $history;
}

function fcd_get_average_review_time_overall() {
    $reviews = get_posts(array(
        'post_status' => ['publish', 'completed'],
        'post_type'   => 'review_request',
        'numberposts' => -1,
        'fields' => 'ids'
    ));
    $total_time = 0; $count = 0;
    foreach ($reviews as $review_id) {
        $start = get_post_meta($review_id, 'review_start_time', true);
        $end   = get_post_meta($review_id, 'review_end_time', true);
        if ($start && $end) { $total_time += ($end - $start) / 3600; $count++; }
    }
    return $count > 0 ? round($total_time / $count, 2) : 0;
}

function fcd_get_average_review_time() {
    $current_user_id = get_current_user_id();
    $reviews = get_posts(array(
        'post_status' => ['publish', 'completed'],
        'post_type'   => 'review_request',
        'numberposts' => -1,
        'meta_query'  => array(
            array(
                'key' => '_assigned_fact_checker',
                'value' => $current_user_id,
                'compare' => '='
            )
        )
    ));
    $total_time = 0;
    $count = 0;
    foreach ($reviews as $review) {
        $start = get_post_meta($review->ID, 'review_start_time', true);
        $end   = get_post_meta($review->ID, 'review_end_time', true);
        if ($start && $end) {
            $total_time += ($end - $start) / 3600; // hours
            $count++;
        }
    }
    return $count > 0 ? round($total_time / $count, 2) : 0;
}

function fcd_get_review_status_counts() {
    $counts = wp_count_posts('review_request');
    return array(
        'pending' => isset($counts->pending) ? (int) $counts->pending : 0,
        'in_progress' => isset($counts->in_progress) ? (int) $counts->in_progress : 0,
        'completed' => isset($counts->completed) ? (int) $counts->completed : 0,
    );
}

function fcd_get_status_counts_for_user($user_id) {
    $statuses = array('pending','in_progress','completed');
    $counts = array('pending'=>0,'in_progress'=>0,'completed'=>0);
    foreach ($statuses as $st) {
        $posts = get_posts(array(
            'post_type'   => 'review_request',
            'post_status' => $st,
            'numberposts' => -1,
            'meta_query'  => array(
                array('key' => '_assigned_fact_checker', 'value' => $user_id, 'compare' => '=')
            ),
            'fields'      => 'ids'
        ));
        $counts[$st] = count($posts);
    }
    return $counts;
}

function fcd_get_decision_counts() {
    $posts = get_posts(array(
        'post_type'   => 'review_request',
        'post_status' => 'completed',
        'numberposts' => -1,
        'meta_key'    => '_fact_check_decision',
        'fields'      => 'ids'
    ));

    $counts = array('approved' => 0, 'rejected' => 0, 'revision' => 0);
    foreach ($posts as $post_id) {
        $decision = get_post_meta($post_id, '_fact_check_decision', true);
        if (isset($counts[$decision])) {
            $counts[$decision]++;
        }
    }
    return $counts;
}

function fcd_get_decision_counts_for_user($user_id) {
    $posts = get_posts(array(
        'post_type'   => 'review_request',
        'post_status' => 'completed',
        'numberposts' => -1,
        'meta_query'  => array(
            array('key' => '_assigned_fact_checker', 'value' => $user_id, 'compare' => '=')
        ),
        'fields'      => 'ids'
    ));
    $counts = array('approved' => 0, 'rejected' => 0, 'revision' => 0);
    foreach ($posts as $post_id) {
        $decision = get_post_meta($post_id, '_fact_check_decision', true);
        if (isset($counts[$decision])) { $counts[$decision]++; }
    }
    return $counts;
}

function fcd_get_average_review_time_for_user($user_id) {
    $reviews = get_posts(array(
        'post_status' => ['publish', 'completed'],
        'post_type'   => 'review_request',
        'numberposts' => -1,
        'meta_query'  => array(
            array('key' => '_assigned_fact_checker', 'value' => $user_id, 'compare' => '=')
        ),
        'fields' => 'ids'
    ));
    $total_time = 0; $count = 0;
    foreach ($reviews as $review_id) {
        $start = get_post_meta($review_id, 'review_start_time', true);
        $end   = get_post_meta($review_id, 'review_end_time', true);
        if ($start && $end) { $total_time += ($end - $start) / 3600; $count++; }
    }
    return $count > 0 ? round($total_time / $count, 2) : 0;
}

// Register custom post type and statuses
add_action('init', function() {
    register_post_type('review_request', array(
        'labels' => ['name' => 'Review Requests', 'singular_name' => 'Review Request'],
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => false,
        'capability_type' => 'post',
        'map_meta_cap' => true,
        'supports' => array('title', 'editor', 'author', 'custom-fields'),
        'menu_icon' => 'dashicons-clipboard',
    ));

    register_post_status('in_progress', [
        'label' => 'In Progress',
        'public' => true,
        'show_in_admin_all_list' => true,
        'show_in_admin_status_list' => true,
        'label_count' => _n_noop('In Progress <span class="count">(%s)</span>', 'In Progress <span class="count">(%s)</span>')
    ]);

    register_post_status('completed', [
        'label' => 'Completed',
        'public' => true,
        'show_in_admin_all_list' => true,
        'show_in_admin_status_list' => true,
        'label_count' => _n_noop('Completed <span class="count">(%s)</span>', 'Completed <span class="count">(%s)</span>')
    ]);
});

// AJAX handlers
add_action('wp_ajax_fcd_assign_to_me', function() {
    if (!current_user_can('fact_checker')) wp_send_json_error('Unauthorized');
    
    $post_id = intval($_POST['post_id']);
    $current_user_id = get_current_user_id();
    $post = get_post($post_id);

    if ($post && $post->post_type === 'review_request') {
        update_post_meta($post_id, '_assigned_fact_checker', $current_user_id);
        wp_send_json_success('Review request assigned to you');
    }
    wp_send_json_error('Assignment failed');
});

add_action('wp_ajax_fcd_reassign_request', function() {
    if (!current_user_can('fact_checker')) wp_send_json_error('Unauthorized');
    
    $post_id = intval($_POST['post_id']);
    $post = get_post($post_id);

    if ($post && $post->post_type === 'review_request') {
        delete_post_meta($post_id, '_assigned_fact_checker');
        
        // Set the post status back to 'pending'
        wp_update_post([
            'ID'          => $post_id,
            'post_status' => 'pending'
        ]);

        wp_send_json_success('Review request reassigned');
    }
    wp_send_json_error('Reassignment failed');
});

add_action('wp_ajax_fcd_set_in_progress', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('Unauthorized');
    $post_id = intval($_POST['post_id']);
    $post = get_post($post_id);

    if ($post && $post->post_type === 'review_request' && get_post_status($post_id) === 'pending') {
        wp_update_post(['ID' => $post_id, 'post_status' => 'in_progress']);
        update_post_meta($post_id, 'review_start_time', current_time('timestamp'));
        wp_send_json_success('Status updated to In Progress');
    }
    wp_send_json_error('No update performed');
});

/**
 * --- MODIFIED: Handles fact check decisions AND sends notifications to the author ---
 */
add_action('wp_ajax_fcd_submit_decision', function() {
    check_ajax_referer('fcd_decision_nonce', '_ajax_nonce');
    if (!current_user_can('fact_checker')) wp_send_json_error('Unauthorized');
    
    $post_id = intval($_POST['post_id']);
    $decision = sanitize_text_field($_POST['decision']);
    $comment = sanitize_textarea_field($_POST['comment']);
    
    // Validate decision type
    if (!in_array($decision, ['approved', 'rejected', 'revision'])) {
        wp_send_json_error('Invalid decision type');
    }
    
    // Validate comment for rejection and revision decisions
    if (in_array($decision, ['rejected', 'revision']) && empty(trim($comment))) {
        wp_send_json_error('Comment is required for rejected or revision decisions');
    }
    
    // Validate comment length (max 1000 characters)
    if (!empty($comment) && strlen($comment) > 1000) {
        wp_send_json_error('Comment cannot exceed 1000 characters');
    }
    
    // Validate post exists and is a review request
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'review_request') {
        wp_send_json_error('Invalid review request');
    }
    
    // Update the review request with decision
    update_post_meta($post_id, '_fact_check_decision', $decision);
    update_post_meta($post_id, '_fact_check_comment', $comment);
    update_post_meta($post_id, 'review_end_time', current_time('timestamp'));
    
    // Update post status to completed
    wp_update_post([
        'ID' => $post_id,
        'post_status' => 'completed'
    ]);
    
    // --- NEW: NOTIFICATION LOGIC ---
    $original_post_id = get_post_meta($post_id, '_original_post_id', true);
    if ($original_post_id) {
        $original_post = get_post($original_post_id);
        $author_id = $original_post->post_author;
        $author_info = get_userdata($author_id);
        
        // Ensure we have a valid author before proceeding
        if ($author_info) {
            // 1. Email Notification
            $subject = sprintf(
                'Fact-Check Decision for Your Post: "%s"',
                $original_post->post_title
            );
            $decision_text = ucfirst($decision === 'revision' ? 'needs revision' : $decision);
            
            $message = sprintf(
                "Hello %s,\n\nA fact-check decision has been made for your post, \"%s\".\n\n",
                $author_info->display_name,
                $original_post->post_title
            );
            $message .= "Decision: " . strtoupper($decision_text) . "\n";
            if (!empty($comment)) {
                $message .= "Fact-Checker's Comment: " . $comment . "\n\n";
            }
            $message .= "You can view your post here: " . get_edit_post_link($original_post_id) . "\n";
            
            wp_mail($author_info->user_email, $subject, $message);
            
            // 2. Dashboard Notification
            $notification_message = sprintf(
                'Fact-check for "<strong>%s</strong>" is complete. Decision: <strong>%s</strong>.',
                esc_html($original_post->post_title),
                strtoupper($decision_text)
            );
            fcd_add_author_notification($author_id, $notification_message, get_edit_post_link($original_post_id));
        }
    }
    // --- END NOTIFICATION LOGIC ---

    wp_send_json_success('Decision submitted successfully');
});

// Add fact check review page
add_action('admin_menu', function() {
    // Hidden page for fact checking interface
    add_submenu_page(
        null, // No parent menu (hidden)
        'Fact Check Review',
        'Fact Check Review',
        'fact_checker',
        'fact_check_review',
        'fcd_render_fact_check_review'
    );
});

// Render the fact check review interface
function fcd_render_fact_check_review() {
    $request_id = isset($_GET['request_id']) ? intval($_GET['request_id']) : 0;
    if (!$request_id) {
        wp_die('Invalid request ID');
    }
    
    $request = get_post($request_id);
    if (!$request || $request->post_type !== 'review_request') {
        wp_die('Review request not found');
    }
    
    $original_post_id = get_post_meta($request_id, '_original_post_id', true);
    $original_post = get_post($original_post_id);
    
    if (!$original_post) {
        wp_die('Original post not found');
    }
    
    // Check if already has a decision
    $existing_decision = get_post_meta($request_id, '_fact_check_decision', true);
    
    // --- NEW: GET THE REFERENCE LINKS AND NOTES FROM THE ORIGINAL POST ---
    $reference_links = get_post_meta($original_post_id, '_fcd_reference_links', true);
    $author_notes = get_post_meta($original_post_id, '_fcd_author_notes', true);
    $author_image_id = get_post_meta($original_post_id, '_fcd_author_image_id', true);
    $author_image_url = $author_image_id ? wp_get_attachment_url($author_image_id) : '';

    // --- NEW: GET POST REVISIONS FOR HISTORY (and reverse for chronological order)---
    $revisions = wp_get_post_revisions($original_post_id);
    $revisions_chronological = array_reverse($revisions);

    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Fact Check Review - <?php echo esc_html($original_post->post_title); ?></title>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <?php wp_head(); ?>
        <style>
            body { 
                margin: 0; 
                padding: 0; 
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; 
                background: #f1f1f1;
                line-height: 1.6;
            }
            .fact-check-header { 
                position: fixed; 
                top: 10; 
                left: 0; 
                right: 0; 
                padding: 15px 30px; 
                z-index: 1000;
                display: flex;
                justify-content: space-between;
                align-items: center;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            }
            .header-title {
                flex: 1;
                margin: 0;
                font-size: 18px;
                font-weight: 600;
            }
            .fact-check-actions { 
                display: flex; 
                gap: 15px; 
                align-items: center;
            }
            .fact-check-btn { 
                padding: 10px 20px; 
                border: none; 
                border-radius: 6px; 
                cursor: pointer; 
                font-weight: 500;
                font-size: 14px;
                transition: all 0.3s ease;
                text-decoration: none;
                display: inline-flex;
                align-items: center;
                gap: 8px;
            }
            .fact-check-btn .dashicons {
                font-size: 20px;
                height: 20px;
                width: 20px;
            }
            .btn-add-decision { 
                background: #0073aa; 
                color: white; 
            }
            .btn-add-decision:hover { 
                background: #005a87; 
                transform: translateY(-1px);
            }
            .btn-history {
                background-color: #ebebeb;
                color: #1d2327;
            }
            .btn-history:hover {
                background-color: #e0e0e1;
            }
            .btn-view-live {
                background-color: #ebebeb;
                color: #1d2327;
            }
            .btn-view-live:hover {
                background-color: #e0e0e1;
            }
            .btn-back { 
                background-color: #ebebeb;
                color: #1d2327;
            }
            .btn-back:hover { 
                background-color: #e0e0e1;
            }
            .fact-check-content { 
                margin-top: 80px; 
                padding: 30px; 
                max-width: 900px; 
                margin-left: auto; 
                margin-right: auto;
            }
            .post-content { 
                background: white; 
                padding: 40px; 
                border-radius: 8px; 
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                margin-bottom: 30px;
            }
            .post-content h1 {
                margin-top: 0;
                font-size: 28px;
                color: #23282d;
                border-bottom: 3px solid #0073aa;
                padding-bottom: 15px;
            }
            .post-meta {
                background: #f8f9fa;
                padding: 20px;
                border-radius: 6px;
                margin-bottom: 30px;
                border-left: 4px solid #0073aa;
            }
            .post-meta p {
                margin: 5px 0;
                color: #555;
            }
            /* --- NEW: STYLES FOR REFERENCE LINKS BOX --- */
            .reference-links {
                background: #fff3cd; /* Light yellow */
                color: #856404;
                border-left: 4px solid #ffb900;
                padding: 20px;
                border-radius: 6px;
                margin-bottom: 30px;
            }
            .reference-links h3 {
                margin-top: 0;
                color: #856404;
            }
            .reference-links a {
                color: #856404;
                text-decoration: underline;
            }
            .reference-links p {
                margin: 0;
            }
            .reference-links p:not(:last-child) {
                margin-bottom: 5px;
            }
            /* --- END NEW STYLES --- */
            .post-body {
                font-size: 16px;
                line-height: 1.7;
            }
            .post-body img {
                max-width: 100%;
                height: auto;
                border-radius: 6px;
                margin: 20px 0;
            }
            .modal {
                display: none;
                position: fixed;
                z-index: 1001;
                left: 0;
                top: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(0,0,0,0.7);
                backdrop-filter: blur(3px);
            }
            .modal-content {
                background-color: #fff;
                margin: 5% auto;
                padding: 0;
                border: 1px solid #d1d5db;
                width: 80%;
                max-width: 600px;
                border-radius: 12px;
                box-shadow: 0 8px 24px rgba(0,0,0,0.15);
                max-height: 80vh;
                overflow-y: auto;
                display: flex;
                flex-direction: column;
            }
             .modal-content.modal-lg {
                max-width: 960px;
            }
            .modal-header {
                color: white;
                padding: 5px 30px;
                border-bottom: 1px solid #eee;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            .modal-header h3 {
                margin: 0;
                font-size: 20px;
                font-weight: 600;
            }
            .close-button {
                background: none;
                border: none;
                color: black;
                font-size: 30px;
                cursor: pointer;
            }

            .close-button:hover {
                background: none;
            }
            .modal-body {
                padding: 30px;
                flex: 1;
                overflow-y: auto;
                max-height: calc(90vh - 200px);
            }
            .decision-buttons {
                display: grid;
                grid-template-columns: 1fr;
                gap: 15px;
                margin-bottom: 30px;
            }
            .decision-btn {
                padding: 15px 20px;
                border: 2px solid transparent;
                border-radius: 8px;
                cursor: pointer;
                font-weight: 600;
                font-size: 16px;
                transition: all 0.3s ease;
                text-align: left;
                background: white;
                position: relative;
            }
            .decision-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            }
            .decision-btn.selected {
                transform: translateY(-2px);
                box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            }
            .decision-btn.selected::after {
                content: "✓";
                position: absolute;
                right: 20px;
                top: 50%;
                transform: translateY(-50%);
                font-size: 20px;
                font-weight: bold;
            }
            .btn-approved { 
                border-color: #46b450; 
                color: #46b450; 
            }
            .btn-approved.selected { 
                background: #46b450; 
                color: white; 
            }
            .btn-rejected { 
                border-color: #dc3232; 
                color: #dc3232; 
            }
            .btn-rejected.selected { 
                background: #dc3232; 
                color: white; 
            }
            .btn-revision { 
                border-color: #ffb900; 
                color: #d68b00; 
            }
            .btn-revision.selected { 
                background: #ffb900; 
                color: #333; 
            }
            .comment-section {
                margin-top: 20px;
            }
            .comment-section label {
                display: block;
                margin-bottom: 10px;
                font-weight: 600;
                color: #23282d;
            }
            textarea { 
                width: 100%; 
                min-height: 120px; 
                margin: 0; 
                padding: 15px; 
                border: 2px solid #ddd; 
                border-radius: 8px;
                font-family: inherit;
                font-size: 14px;
                line-height: 1.5;
                resize: vertical;
                transition: border-color 0.3s ease;
            }
            textarea:focus {
                outline: none;
                border-color: #0073aa;
                box-shadow: 0 0 0 3px rgba(0, 115, 170, 0.1);
            }
            .modal-footer {
                padding: 20px 30px;
                background: #f8f9fa;
                display: flex;
                justify-content: space-between;
                align-items: center;
                border-top: 1px solid #eee;
            }
            .modal-buttons { 
                display: flex; 
                gap: 15px; 
            }
            .modal-btn { 
                padding: 12px 24px; 
                border: none; 
                border-radius: 6px; 
                cursor: pointer; 
                font-weight: 500;
                font-size: 14px;
                transition: all 0.3s ease;
            }
            .btn-submit { 
                background: #46b450; 
                color: white; 
            }
            .btn-submit:hover { 
                background: #3e9c47; 
            }
            .decision-indicator {
                background: #d4edda;
                color: #155724;
                padding: 12px 16px;
                border-radius: 6px;
                margin-left: 15px;
                font-weight: 600;
                font-size: 14px;
            }
            .selected-decision {
                color: #666;
                font-style: italic;
                font-size: 14px;
            }
             /* --- NEW: HISTORY MODAL STYLES --- */
            .history-timeline {
                list-style: none;
                padding: 0;
                margin: 0;
                position: relative;
            }
            .history-timeline:before {
                content: '';
                position: absolute;
                top: 0;
                left: 10px;
                height: 100%;
                width: 2px;
                background: #e0e0e0;
            }
            .history-item {
                margin-bottom: 20px;
                position: relative;
                padding-left: 35px;
            }
            .history-item:before {
                content: '';
                position: absolute;
                left: 3px;
                top: 5px;
                width: 16px;
                height: 16px;
                border-radius: 50%;
                background: #0073aa;
                border: 2px solid #fff;
                z-index: 1;
            }
            .history-item.original-post:before {
                background: #46b450;
            }
            .history-item-content {
                background: #f8f9fa;
                padding: 15px;
                border-radius: 6px;
                border: 1px solid #e0e0e0;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            .history-item-content .revision-author {
                font-weight: bold;
                color: #23282d;
            }
            .history-item-content .revision-date {
                font-size: 13px;
                color: #666;
            }
            .btn-view-changes {
                background: #0073aa;
                color: #fff;
                border: none;
                padding: 5px 10px;
                font-size: 12px;
                border-radius: 4px;
                cursor: pointer;
            }
             /* --- NEW: DIFF MODAL STYLES --- */
            #diffModal .diff {
                width: 100%;
                border-collapse: collapse;
            }
            #diffModal .diff th {
                background: #f1f1f1;
                padding: 8px;
                font-size: 14px;
            }
            #diffModal .diff td {
                padding: 8px;
                font-family: monospace;
                font-size: 13px;
                vertical-align: top;
            }
            #diffModal .diff-deletedline {
                background: #fdd;
            }
            #diffModal .diff-addedline {
                background: #dfd;
            }
            #diffModal .diff-context {
                background: #f1f1f1;
            }
            .loading-spinner {
                display: block;
                margin: 40px auto;
                width: 50px;
                height: 50px;
                border: 3px solid #f3f3f3;
                border-top: 3px solid #0073aa;
                border-radius: 50%;
                animation: spin 1s linear infinite;
            }
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            @media (max-width: 768px) {
                .fact-check-header {
                    padding: 12px 20px;
                    flex-direction: column;
                    gap: 10px;
                }
                .header-title {
                    font-size: 16px;
                }
                .fact-check-content {
                    padding: 20px 15px;
                    margin-top: 100px;
                }
                .post-content {
                    padding: 25px 20px;
                }
                .modal-content {
                    width: 95%;
                    margin: 5% auto;
                }
                .decision-btn {
                    font-size: 14px;
                    padding: 12px 16px;
                }
            }
        </style>
    </head>
    <body>
        <div class="fact-check-header">
            <div></div>
            <div class="fact-check-actions">
                <?php if (!$existing_decision): ?>
                    <button class="fact-check-btn btn-add-decision" onclick="showModal('decisionModal')">Add Verdict</button>
                <?php endif; ?>
                <button class="fact-check-btn btn-history" onclick="showModal('historyModal')">History</button>
                <button class="fact-check-btn btn-view-live" onclick="window.open('<?php echo esc_url(get_permalink($original_post_id)); ?>', '_blank', 'noopener,noreferrer')">View Live Post</button>
                <button class="fact-check-btn btn-back" onclick="window.location.href='<?php echo admin_url('admin.php?page=fact_checker_review_requests'); ?>'">Back to Reviews</button>
            </div>
        </div>
        
        <div class="fact-check-content">
            <div class="post-content">
                <h1><?php echo esc_html($original_post->post_title); ?></h1>
                <div class="post-meta">
                    <p><strong>Author:</strong> <?php echo esc_html(get_the_author_meta('display_name', $original_post->post_author)); ?></p>
                    <p><strong>Published:</strong> <?php echo esc_html(get_the_date('', $original_post)); ?></p>
                    <p><strong>Status:</strong> <?php echo esc_html(get_post_status($original_post)); ?></p>
                </div>
                
                <?php // --- NEW: DISPLAY THE REFERENCE LINKS TO THE FACT CHECKER --- ?>
                 <?php if (!empty($author_notes) || !empty($author_image_url) || !empty($reference_links)): ?>
                    <div class="reference-links">
                        <h3>Author's Notes & References</h3>
                        <?php if (!empty($author_notes)): ?>
                            <p><strong>Notes:</strong><br><?php echo nl2br(esc_html($author_notes)); ?></p>
                        <?php endif; ?>
                        
                        <?php if (!empty($author_image_url)): ?>
                            <p><strong>Reference Image:</strong><br><a href="<?php echo esc_url($author_image_url); ?>" target="_blank"><img src="<?php echo esc_url($author_image_url); ?>" style="max-width:200px; height:auto; border:1px solid #ccc; margin-top:5px;"></a></p>
                        <?php endif; ?>

                        <?php if (!empty($reference_links)): ?>
                            <p><strong>Links:</strong><br>
                            <?php
                                // Automatically turn URLs into clickable links and respect line breaks
                                echo wpautop(make_clickable(esc_html($reference_links)));
                            ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="post-body">
                    <?php echo apply_filters('the_content', $original_post->post_content); ?>
                </div>
            </div>
        </div>

        <!-- Decision Modal -->
        <div id="decisionModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Fact-Check Decision</h3>
                    <button class="close-button" onclick="closeModal('decisionModal')">&times;</button>
                </div>
                <div class="modal-body">
                    
                    <div class="decision-buttons">
                        <div class="decision-btn btn-approved" data-decision="approved">
                            <strong>✓ Approved</strong>
                            <br><small>The post is accurate and can be published as-is</small>
                        </div>
                        <div class="decision-btn btn-rejected" data-decision="rejected">
                            <strong>✗ Rejected</strong>
                            <br><small>The post contains significant inaccuracies and should not be published</small>
                        </div>
                        <div class="decision-btn btn-revision" data-decision="revision">
                            <strong>⚠ For Revision</strong>
                            <br><small>The post needs corrections or improvements before publication</small>
                        </div>
                    </div>

                    <div class="comment-section">
                        <label for="factCheckComment">Additional Comments (Optional)</label>
                        <textarea id="factCheckComment" placeholder="Add any specific feedback, corrections needed, or additional notes to help improve this post..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="selected-decision" id="selectedDecisionText">Please select a decision above</div>
                    <div class="modal-buttons">
                        <button class="modal-btn btn-submit" id="submitBtn" onclick="submitDecision()" disabled>Submit Decision</button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- NEW: History Modal -->
        <div id="historyModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Post Revision History</h3>
                     <button class="close-button" onclick="closeModal('historyModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <ul class="history-timeline">
                         <li class="history-item original-post">
                            <div class="history-item-content">
                                <div>
                                    <p class="revision-author">Original post created</p>
                                    <p class="revision-date">
                                        <?php echo esc_html(date_i18n(get_option('date_format') . ' @ ' . get_option('time_format'), strtotime($original_post->post_date))); ?>
                                    </p>
                                </div>
                            </div>
                        </li>

                        <?php 
                        $previous_revision = $original_post; // Start comparison from the original post
                        if (!empty($revisions_chronological)): 
                            foreach ($revisions_chronological as $revision): 
                                $author = get_the_author_meta('display_name', $revision->post_author);
                                $date = date_i18n(get_option('date_format') . ' @ ' . get_option('time_format'), strtotime($revision->post_modified));
                            ?>
                                <li class="history-item">
                                    <div class="history-item-content">
                                        <div>
                                            <p class="revision-author"><?php echo esc_html($author); ?> made an edit</p>
                                            <p class="revision-date"><?php echo esc_html($date); ?></p>
                                        </div>
                                        <button class="btn-view-changes" 
                                                data-from="<?php echo esc_attr($previous_revision->ID); ?>" 
                                                data-to="<?php echo esc_attr($revision->ID); ?>">View Changes</button>
                                    </div>
                                </li>
                            <?php 
                            $previous_revision = $revision; // Set the current revision as the "previous" for the next iteration
                            endforeach; 
                        else: ?>
                             <li class="history-item"><p>No edits have been made since the original post.</p></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>

        <!-- NEW: Diff Modal -->
        <div id="diffModal" class="modal">
            <div class="modal-content modal-lg">
                <div class="modal-header">
                    <h3>Viewing Changes</h3>
                    <button class="close-button" onclick="closeModal('diffModal')">&times;</button>
                </div>
                <div class="modal-body" id="diffModalBody">
                    <div class="loading-spinner"></div>
                </div>
                <div class="modal-footer">
                    <div class="modal-buttons">
                        <button class="modal-btn btn-cancel" onclick="closeModal('diffModal')">Close</button>
                    </div>
                </div>
            </div>
        </div>


        <script src="<?php echo includes_url('js/jquery/jquery.min.js'); ?>"></script>
        <script>
            let currentDecision = '';
            const requestId = <?php echo $request_id; ?>;

            function showModal(modalId) {
                document.getElementById(modalId).style.display = 'block';
                document.body.style.overflow = 'hidden';
            }

            function closeModal(modalId) {
                document.getElementById(modalId).style.display = 'none';
                document.body.style.overflow = 'auto';

                if (modalId === 'decisionModal') {
                    // Reset selections only for decision modal
                    document.querySelectorAll('.decision-btn').forEach(btn => {
                        btn.classList.remove('selected');
                    });
                    currentDecision = '';
                    updateSubmitButton();
                } else if (modalId === 'diffModal') {
                    // Reset diff modal content
                    document.getElementById('diffModalBody').innerHTML = '<div class="loading-spinner"></div>';
                }
            }

            // Handle decision button clicks
            document.querySelectorAll('.decision-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    // Remove selection from all buttons
                    document.querySelectorAll('.decision-btn').forEach(b => b.classList.remove('selected'));
                    // Add selection to clicked button
                    this.classList.add('selected');
                    currentDecision = this.dataset.decision;
                    updateSubmitButton();
                });
            });

            function updateSubmitButton() {
                const submitBtn = document.getElementById('submitBtn');
                const selectedText = document.getElementById('selectedDecisionText');
                
                if (currentDecision) {
                    submitBtn.disabled = false;
                    const decisionNames = {
                        'approved': 'Approved',
                        'rejected': 'Rejected',
                        'revision': 'For Revision'
                    };
                    selectedText.textContent = `Selected: ${decisionNames[currentDecision]}`;
                    selectedText.style.color = '#46b450';
                } else {
                    submitBtn.disabled = true;
                    selectedText.textContent = 'Please select a decision above';
                    selectedText.style.color = '#666';
                }
            }

            function submitDecision() {
                if (!currentDecision) {
                    FCDConfirmationModal.show(
                        'Decision Required',
                        'Please select a decision first.',
                        function() {
                            // Focus on decision buttons
                            document.querySelector('.decision-btn').focus();
                        }
                    );
                    return;
                }

                // Show confirmation modal before submitting
                FCDConfirmationModal.show(
                    'Confirm Submission',
                    'Are you sure you want to submit this decision?',
                    function() {
                        // On confirm, proceed with submission
                        const comment = document.getElementById('factCheckComment').value;
                        const submitBtn = document.getElementById('submitBtn');
                        
                        // Disable button and show loading
                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Submitting...';
                        
                        jQuery.post(ajaxurl, {
                            action: 'fcd_submit_decision',
                            _ajax_nonce: '<?php echo wp_create_nonce("fcd_decision_nonce"); ?>',
                            post_id: requestId,
                            decision: currentDecision,
                            comment: comment
                        }, function(response) {
                            if (response.success) {
                                FCDConfirmationModal.show(
                                    'Success',
                                    'Decision submitted successfully!',
                                    function() {
                                        window.location.href = '<?php echo admin_url('admin.php?page=fact_checker_review_requests'); ?>';
                                    },
                                    null,
                                    true
                                );
                            } else {
                                FCDConfirmationModal.show(
                                    'Error',
                                    'Error submitting decision: ' + response.data,
                                    function() {
                                        submitBtn.disabled = false;
                                        submitBtn.textContent = 'Submit Decision';
                                    }
                                );
                                submitBtn.textContent = 'Submit Decision';
                            }
                        }).fail(function() {
                            FCDConfirmationModal.show(
                                'Error',
                                'Error submitting decision. Please try again.',
                                function() {
                                    submitBtn.disabled = false;
                                    submitBtn.textContent = 'Submit Decision';
                                }
                            );
                            submitBtn.textContent = 'Submit Decision';
                        });
                    }
                );
            }

            // NEW: Handle "View Changes" button click
            jQuery(document).on('click', '.btn-view-changes', function() {
                var fromId = jQuery(this).data('from');
                var toId = jQuery(this).data('to');
                
                showModal('diffModal');

                jQuery.post(ajaxurl, {
                    action: 'fcd_get_revision_diff',
                    _ajax_nonce: '<?php echo wp_create_nonce("fcd_diff_nonce"); ?>',
                    from_id: fromId,
                    to_id: toId
                }, function(response) {
                    if (response.success) {
                        jQuery('#diffModalBody').html(response.data.diff_html);
                    } else {
                        jQuery('#diffModalBody').html('<p>Could not load changes. ' + response.data + '</p>');
                    }
                }).fail(function() {
                    jQuery('#diffModalBody').html('<p>An error occurred while trying to load the changes.</p>');
                });
            });

            // Close modal when clicking outside
            window.onclick = function(event) {
                const decisionModal = document.getElementById('decisionModal');
                const historyModal = document.getElementById('historyModal');
                const diffModal = document.getElementById('diffModal');
                
                if (event.target === decisionModal) closeModal('decisionModal');
                if (event.target === historyModal) closeModal('historyModal');
                if (event.target === diffModal) closeModal('diffModal');
            }

        </script>
    </body>
    </html>
    <?php
    wp_footer();
}

// --- ***MODIFIED***: Render Review Requests Table without Comments Column ---
function fcd_render_review_requests() {
    $search   = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
    $status   = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
    $fact     = isset($_GET['fact_checker']) ? intval($_GET['fact_checker']) : 0;
    $date_from = isset($_GET['date_from']) ? sanitize_text_field($_GET['date_from']) : '';
    $date_to   = isset($_GET['date_to']) ? sanitize_text_field($_GET['date_to']) : '';

    $query_args = [
        'post_type'      => 'review_request',
        'posts_per_page' => -1,
        'orderby'        => isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : 'date',
        'order'          => isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'DESC',
        's'              => $search
    ];

    if (!empty($status)) {
        $query_args['post_status'] = $status;
    } else {
        $query_args['post_status'] = ['pending', 'in_progress', 'completed', 'publish'];
    }

    if ($fact) $query_args['author'] = $fact;

    if ($date_from || $date_to) {
        $query_args['date_query'] = [['after' => $date_from ?: '', 'before' => $date_to ?: '', 'inclusive' => true]];
    }

    $requests = get_posts($query_args);
    $current_user_id = get_current_user_id();
    ?>
    <div class="wrap">
        <h1 style="margin-bottom: 20px;">Review Requests</h1>
        <form method="get">
            <input type="hidden" name="page" value="fact_checker_review_requests" />
            <div class="fcd-filter-container" style="display: flex; flex-wrap: wrap; gap: 10px; width: 100%; align-items: center; margin-bottom: 15px;">
                <input type="text" name="s" placeholder="Search..." value="<?php echo esc_attr($search); ?>" style="flex: 1; min-width: 200px;" />
                <select name="status" style="flex: 0 0 150px;">
                    <option value="">All Statuses</option>
                    <option value="pending" <?php selected($status, 'pending'); ?>>Pending</option>
                    <option value="in_progress" <?php selected($status, 'in_progress'); ?>>In Progress</option>
                    <option value="completed" <?php selected($status, 'completed'); ?>>Reviewed</option>
                </select>
                <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>" style="flex: 0 0 150px;" />
                <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>" style="flex: 0 0 150px;" />
                <button class="button" style="flex: 0 0 auto;">Filter</button>
            </div>
        </form>

        <?php if ($requests): ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">
                <thead>
                    <tr><th>Title</th><th>Status</th><th>Submitted By</th><th>Assigned To</th><th>Date Posted</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php 
                    $has_visible_requests = false;
                    foreach ($requests as $req):
                        $submitter = get_userdata($req->post_author);
                        $assigned_fact_checker_id = get_post_meta($req->ID, '_assigned_fact_checker', true);
                        $assigned_fact_checker = $assigned_fact_checker_id ? get_userdata($assigned_fact_checker_id) : null;
                        $is_assigned_to_me = ($assigned_fact_checker_id == $current_user_id);
                        $is_unassigned = empty($assigned_fact_checker_id);
                        $has_started = (get_post_status($req) === 'in_progress');
                        $is_completed = in_array(get_post_status($req), ['completed', 'publish']);

                        // If the post is assigned to someone else, skip rendering this row for the current user.
                        if (!$is_unassigned && !$is_assigned_to_me) {
                            continue;
                        }
                        $has_visible_requests = true;
                        ?>
                        <tr data-request-id="<?php echo $req->ID; ?>">
                            <td><?php echo esc_html($req->post_title); ?></td>
                            <td>
                                <span class="fcd-status fcd-status-<?php echo esc_attr(get_post_status($req)); ?>">
                                    <?php echo esc_html(get_post_status_object(get_post_status($req))->label); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html($submitter ? $submitter->display_name : 'N/A'); ?></td>
                            <td><?php echo esc_html($assigned_fact_checker ? $assigned_fact_checker->display_name : 'Unassigned'); ?></td>
                            <td><?php echo esc_html(get_the_date('', $req)); ?></td>
                            <td class="actions-cell">
                                <?php
                                $original_post_id = get_post_meta($req->ID, '_original_post_id', true);
                                if ($original_post_id) {
                                    echo '<a class="button" href="' . esc_url(get_permalink($original_post_id)) . '" target="_blank">View Original Post</a>';
                                }
                                
                                // --- STRICT BUTTON VISIBILITY LOGIC ---
                                if ($is_completed) {
                                    // CASE 1: The review is finished. Show the final decision badge.
                                    $decision = get_post_meta($req->ID, '_fact_check_decision', true);
                                    $color = $decision === 'approved' ? '#155724' : ($decision === 'rejected' ? '#721c24' : '#856404');
                                    $bg_color = $decision === 'approved' ? '#d4edda' : ($decision === 'rejected' ? '#f8d7da' : '#fff3cd');
                                    echo '<span class="decision-badge" style="background-color:' . $bg_color . '; color:' . $color . '; padding: 4px 8px; border-radius: 3px; font-size: 12px; margin-left: 5px; font-weight: bold;">';
                                    echo ucfirst(esc_html($decision ?: 'Completed'));
                                    echo '</span>';

                                } elseif ($is_unassigned) {
                                    // CASE 2: The review is not assigned to anyone. ANY fact-checker can assign it to themselves.
                                    echo '<button class="button assign-btn" data-id="' . $req->ID . '">Assign to Me</button>';

                                } elseif ($is_assigned_to_me) {
                                    // CASE 3: The review IS assigned, and it is assigned to ME (the current user).
                                    // ONLY I can see these buttons.
                                    if (!$has_started) {
                                        echo '<button class="button button-primary start-btn" data-id="' . $req->ID . '">Start Review</button>';
                                    } else {
                                        echo '<a class="button button-primary" href="' . admin_url('admin.php?page=fact_check_review&request_id=' . $req->ID) . '">Continue Review</a>';
                                    }
                                    echo ' <button class="button reassign-btn" data-id="' . $req->ID . '">Reassign</button>';
                                    
                                } else {
                                    // CASE 4: The review IS assigned, but to SOMEONE ELSE.
                                    // This block is intentionally left empty so no action buttons are displayed.
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    
                    <?php if (!$has_visible_requests): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 40px; color: #666;">
                                <div style="margin-bottom: 20px;">
                                    <span class="dashicons dashicons-clock" style="font-size: 48px; color: #ccc;"></span>
                                </div>
                                <h3>No Pending Reviews</h3>
                                <p>There are currently no review requests available for you to work on.</p>
                                <p>New review requests will appear here when authors submit content for fact-checking.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div style="background: #fff; padding: 40px; text-align: center; border: 1px solid #ddd; border-radius: 4px;">
                <div style="margin-bottom: 20px;">
                    <span class="dashicons dashicons-clock" style="font-size: 48px; color: #ccc;"></span>
                </div>
                <h3>No Review Requests Found</h3>
                <p>There are currently no review requests matching your search criteria.</p>
                <p>Try adjusting your filters or check back later for new submissions.</p>
            </div>
        <?php endif; ?>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        // Handle "Assign to Me" button click
        $('.assign-btn').on('click', function() {
            var requestId = $(this).data('id');
            var button = $(this);
            button.prop('disabled', true).text('Assigning...');
            
            $.post(ajaxurl, {
                action: 'fcd_assign_to_me',
                post_id: requestId
            }, function(response) {
                if (response.success) {
                    location.reload(); // Reload to show correct status for everyone
                } else {
                    FCDConfirmationModal.show(
                        'Error',
                        'Failed to assign request: ' + (response.data || 'Unknown error'),
                        function() {
                            button.prop('disabled', false).text('Assign to Me');
                        }
                    );
                }
            });
        });

        function bindStartReviewButton() {
            $('.start-btn').off('click').on('click', function() {
                var requestId = $(this).data('id');
                $(this).prop('disabled', true).text('Starting...');
                $.post(ajaxurl, {
                    action: 'fcd_set_in_progress',
                    post_id: requestId
                }, function(response) {
                    if (response.success) {
                        window.location.href = '<?php echo admin_url('admin.php?page=fact_check_review&request_id='); ?>' + requestId;
                    } else {
                        FCDConfirmationModal.show(
                            'Error',
                            'Failed to start review: ' + (response.data || 'Unknown error'),
                            function() {
                                $(this).prop('disabled', false).text('Start Review');
                            }
                        );
                    }
                });
            });
        }

        function bindReassignButton() {
            $('.reassign-btn').off('click').on('click', function() {
                var requestId = $(this).data('id');
                var button = $(this);
                
                FCDConfirmationModal.confirmReassign(requestId, function() {
                    button.prop('disabled', true).text('Reassigning...');
                    $.post(ajaxurl, {
                        action: 'fcd_reassign_request',
                        post_id: requestId
                    }, function(response) {
                        if (response.success) {
                            location.reload(); // Reload to show correct status for everyone
                        } else {
                            FCDConfirmationModal.show(
                                'Error',
                                'Failed to reassign request: ' + (response.data || 'Unknown error'),
                                function() {
                                    button.prop('disabled', false).text('Reassign');
                                }
                            );
                        }
                    });
                });
            });
        }

        bindStartReviewButton();
        bindReassignButton();
    });
    </script>
    <?php
}


// --- MODIFIED: Render Fact-Check History Table with better Comments column ---
function fcd_render_fact_check_history() {
    $search   = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
    $decision = isset($_GET['decision']) ? sanitize_text_field($_GET['decision']) : '';
    $date_from = isset($_GET['date_from']) ? sanitize_text_field($_GET['date_from']) : '';
    $date_to   = isset($_GET['date_to']) ? sanitize_text_field($_GET['date_to']) : '';
    $current_user_id = get_current_user_id();

    $query_args = [
        'post_type'      => 'review_request',
        'posts_per_page' => -1,
        'post_status'    => ['publish', 'completed'],
        'orderby'        => isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : 'date',
        'order'          => isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'DESC',
        's'              => $search,
        'meta_query'     => [
            'relation' => 'AND',
            [
                'key'   => '_assigned_fact_checker',
                'value' => $current_user_id,
            ],
        ],
    ];

    if ($decision) {
        $query_args['meta_query'][] = ['key' => '_fact_check_decision', 'value' => $decision];
    }
    
    if ($date_from || $date_to) {
        $query_args['date_query'] = [['after' => $date_from ?: '', 'before' => $date_to ?: '', 'inclusive' => true]];
    }

    $history_posts = get_posts($query_args);
    ?>
    <div class="wrap">
        <h1 style="margin-bottom: 20px;">Fact-Check History</h1>
        <form method="get">
            <input type="hidden" name="page" value="fact_check_history" />
            <div class="fcd-filter-container" style="display: flex; flex-wrap: wrap; gap: 10px; width: 100%; align-items: center; margin-bottom: 15px;">
                <input type="text" name="s" placeholder="Search your past fact-checks..." value="<?php echo esc_attr($search); ?>" style="flex: 1; min-width: 200px;" />
                <select name="decision" style="flex: 0 0 150px;">
                    <option value="">All Decisions</option>
                    <option value="approved" <?php selected($decision, 'approved'); ?>>Approved</option>
                    <option value="rejected" <?php selected($decision, 'rejected'); ?>>Rejected</option>
                    <option value="revision" <?php selected($decision, 'revision'); ?>>For Revision</option>
                </select>
                <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>" style="flex: 0 0 150px;" />
                <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>" style="flex: 0 0 150px;" />
                <button class="button" style="flex: 0 0 auto;">Filter</button>
            </div>
        </form>

        <table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">
            <thead>
                <tr><th>Title</th><th>Decision</th><th>Comment</th><th>Date Posted</th><th>Date Reviewed</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if ($history_posts): foreach ($history_posts as $post):
                    $decision_val = get_post_meta($post->ID, '_fact_check_decision', true) ?: '—';
                    $comment = get_post_meta($post->ID, '_fact_check_comment', true) ?: '—';
                ?>
                    <tr>
                        <td><?php echo esc_html($post->post_title); ?></td>
                        <td>
                            <span class="decision-badge" style="background: <?php 
                                echo $decision_val === 'approved' ? '#d4edda' : ($decision_val === 'rejected' ? '#f8d7da' : '#fff3cd'); 
                            ?>; color: <?php 
                                echo $decision_val === 'approved' ? '#155724' : ($decision_val === 'rejected' ? '#721c24' : '#856404'); 
                            ?>; padding: 4px 8px; border-radius: 3px; font-size: 12px;">
                                <?php echo ucfirst(esc_html($decision_val)); ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            if (!empty($comment) && $comment !== '—') {
                                echo esc_html(wp_trim_words($comment, 6, '...'));
                                echo ' <a href="#" class="fcd-view-comment-trigger fcd-view-comment-table-link" data-comment="' . esc_attr($comment) . '">(View)</a>';
                            } else {
                                echo '—';
                            }
                            ?>
                        </td>
                        <td><?php echo esc_html(get_the_date('', $post)); ?></td>
                        <td><?php echo esc_html(get_the_modified_date('', $post)); ?></td>
                        <td>
                           <?php
                            $original_post_id = get_post_meta($post->ID, '_original_post_id', true);
                            if ($original_post_id) {
                                echo '<a class="button" href="' . esc_url(get_permalink($original_post_id)) . '" target="_blank">View Original Post</a>';
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6">No past fact-checks found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

// Helper: Add notification
function fcd_add_notification($user_id, $message, $link = '') {
    global $wpdb;
    $table = $wpdb->prefix . 'fact_checker_notifications';
    $wpdb->insert($table, ['user_id' => $user_id, 'message' => $message, 'link' => $link]);
}

// Trigger notifications for key events
add_action('wp_insert_post', function($post_id, $post, $update) {
    if ($update || $post->post_type !== 'review_request' || $post->post_status === 'auto-draft') {
        return;
    }
    $fact_checkers = get_users(['role' => 'fact_checker']);
    foreach ($fact_checkers as $fc) {
        fcd_add_notification($fc->ID, 'New Review Request: ' . get_the_title($post_id), get_edit_post_link($post_id));
        wp_mail($fc->user_email, 'New Review Request Submitted', 'A new review request "' . get_the_title($post_id) . '" is available. ' . admin_url('admin.php?page=fact_checker_review_requests'));
    }
}, 10, 3);


// AJAX handlers for notifications
add_action('wp_ajax_fcd_get_notifications', function() {
    if (!current_user_can('fact_checker')) wp_send_json_error('Unauthorized');
    
    global $wpdb;
    $user_id = get_current_user_id();
    $table = $wpdb->prefix . 'fact_checker_notifications';
    
    $notifications = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE user_id = %d AND is_read = 0 ORDER BY created_at DESC LIMIT 10",
        $user_id
    ));
    
    wp_send_json_success($notifications);
});

add_action('wp_ajax_fcd_mark_notifications_read', function() {
    if (!current_user_can('fact_checker')) wp_send_json_error('Unauthorized');
    
    global $wpdb;
    $user_id = get_current_user_id();
    $table = $wpdb->prefix . 'fact_checker_notifications';
    
    $wpdb->update(
        $table,
        ['is_read' => 1],
        ['user_id' => $user_id],
        ['%d'],
        ['%d']
    );
    
    wp_send_json_success('Notifications marked as read');
});

// Admin badge on menu
add_filter('add_menu_classes', function($menu) {
    if (!current_user_can('fact_checker')) return $menu;
    
    global $wpdb;
    $user_id = get_current_user_id();
    $table = $wpdb->prefix . 'fact_checker_notifications';
    $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE user_id = %d AND is_read = 0", $user_id));
    
    if ($count > 0) {
        foreach ($menu as &$item) {
            if ($item[2] === 'fact_checker_dashboard') {
                $item[0] .= " <span class='update-plugins count-$count'><span class='plugin-count'>$count</span></span>";
            }
        }
    }
    return $menu;
});

// --- NEW: AUTHOR NOTIFICATION FUNCTIONS ---

// NEW: Helper function to add notifications for authors
function fcd_add_author_notification($user_id, $message, $link = '') {
    global $wpdb;
    $table = $wpdb->prefix . 'fcd_author_notifications';
    $wpdb->insert($table, ['user_id' => $user_id, 'message' => $message, 'link' => $link]);
}

// NEW: Display admin notices for authors based on notifications in the DB
function fcd_display_author_notifications() {
    if (!current_user_can('edit_posts') || current_user_can('fact_checker')) {
        return;
    }
    
    global $wpdb;
    $table = $wpdb->prefix . 'fcd_author_notifications';
    $user_id = get_current_user_id();
    
    $notifications = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE user_id = %d AND is_read = 0 ORDER BY created_at DESC",
        $user_id
    ));
    
    if ($notifications) {
        foreach ($notifications as $note) {
            printf(
                '<div class="notice notice-info is-dismissible fcd-author-notification" data-id="%d"><p>%s <a href="%s">View Post</a></p></div>',
                esc_attr($note->id),
                wp_kses_post($note->message),
                esc_url($note->link)
            );
        }
    }
}
add_action('admin_notices', 'fcd_display_author_notifications');

// NEW: AJAX handler to mark author notifications as read when dismissed
add_action('wp_ajax_fcd_mark_author_notification_read', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('Unauthorized');
    
    global $wpdb;
    $table = $wpdb->prefix . 'fcd_author_notifications';
    $notification_id = intval($_POST['notification_id']);
    $user_id = get_current_user_id();

    $wpdb->update(
        $table,
        ['is_read' => 1],
        ['id' => $notification_id, 'user_id' => $user_id],
        ['%d'],
        ['%d', '%d']
    );
    
    wp_send_json_success('Notification dismissed.');
});

// --- NEW: AJAX HANDLER FOR REVISION DIFF ---
add_action('wp_ajax_fcd_get_revision_diff', function() {
    try {
        check_ajax_referer('fcd_diff_nonce', '_ajax_nonce');
        if (!current_user_can('fact_checker')) {
            wp_send_json_error('Unauthorized user.');
        }

        $from_id = isset($_POST['from_id']) ? intval($_POST['from_id']) : 0;
        $to_id = isset($_POST['to_id']) ? intval($_POST['to_id']) : 0;

        // A revision's post type is 'revision', but the main post is not. We get the object regardless.
        $from = get_post($from_id);
        $to = get_post($to_id);

        if (!$from) {
             wp_send_json_error('Could not load the "from" revision (ID: ' . $from_id . '). It may have been deleted.');
        }
        if (!$to) {
             wp_send_json_error('Could not load the "to" revision (ID: ' . $to_id . '). It may have been deleted.');
        }

        // Ensure the diff library is loaded
        if (!function_exists('wp_text_diff')) {
            require_once(ABSPATH . 'wp-admin/includes/diff.php');
        }

        $fields = ['post_title', 'post_content'];
        $diff_html = '';

        foreach ($fields as $field) {
            $left = isset($from->$field) ? $from->$field : '';
            $right = isset($to->$field) ? $to->$field : '';
            
            $args = [
                'title'       => '<h4>' . ucfirst(str_replace('post_', '', $field)) . ' Changes</h4>',
                'title_left'  => 'Previous Version',
                'title_right' => 'Selected Version',
            ];

            $diff = wp_text_diff($left, $right, $args);

            if ($diff) {
                $diff_html .= $diff;
            }
        }
        
        if (empty($diff_html)) {
            $diff_html = '<p>No changes were found in the title or content for this specific edit.</p>';
        }

        wp_send_json_success(['diff_html' => $diff_html]);

    } catch (Exception $e) {
        wp_send_json_error('A server error occurred: ' . $e->getMessage());
    }
});


// --- *** FIXED: Enqueue admin JS for both Authors and Fact Checkers *** ---
add_action('admin_enqueue_scripts', function($hook) {
    // More robust check for all plugin pages
    $is_plugin_page = (
        'edit.php' === $hook || // The main posts list
        'post.php' === $hook || // The post edit screen
        strpos($hook, 'fact_checker_dashboard') !== false ||
        strpos($hook, 'fact_checker_review_requests') !== false ||
        strpos($hook, 'fact_check_history') !== false ||
        strpos($hook, 'fact_check_review') !== false
    );

    if (!$is_plugin_page) {
        return;
    }

    // --- CONSOLIDATED SCRIPT LOADING ---

    // 1. Load the confirmation modal script for any user who might need it.
    if (current_user_can('edit_posts')) {
        // Enqueue a placeholder for the modal script, assuming it exists at this path
        wp_enqueue_script('fcd-confirmation-modal', plugin_dir_url(__FILE__) . 'confirmation-modal.js', array('jquery'), '1.0.0', true);

        // --- ***FIX: ADDED INLINE SCRIPT TO HANDLE COMMENT ICON CLICKS*** ---
        // This script provides the functionality for the comment icon, which was previously missing.
        $comment_viewer_script = "
            jQuery(document).ready(function($) {
                // Use delegation to ensure the click handler works even if content is loaded via AJAX.
                $('body').on('click', '.fcd-view-comment-trigger', function(e) {
                    e.preventDefault();

                    // Check if the Confirmation Modal object is available.
                    if (typeof FCDConfirmationModal === 'undefined') {
                        alert('Comment viewer functionality is missing. Please contact support.');
                        return;
                    }

                    var comment = $(this).data('comment');
                    if (!comment) {
                        return; // Do nothing if the comment is empty.
                    }

                    // Replace newline characters with <br> for proper HTML display.
                    var formattedComment = comment.replace(/\\n/g, '<br>');

                    // Try to find the post title from the table row for better context.
                    var postTitle = $(this).closest('tr').find('.row-title').text();
                    var modalTitle = 'Fact-Checker Comment on: ' + (postTitle || 'This Item');

                    // Display the comment using the existing modal system.
                    // The parameters are: title, message, onConfirm, onCancel, isNotice (shows only an 'OK' button).
                    FCDConfirmationModal.show(modalTitle, formattedComment, null, null, true);
                });
            });
        ";
        // Add the script inline, ensuring it loads after jQuery and the modal script.
        wp_add_inline_script('fcd-confirmation-modal', $comment_viewer_script);
    }
    
    // 2. Load edit history scripts for authors (specifically on the post edit screen)
    if ( ($hook === 'post.php') && current_user_can('edit_posts') && !current_user_can('edit_others_posts')) {
        wp_enqueue_script('fcd-edit-history', plugin_dir_url(__FILE__) . 'fcd-edit-history.js', array('jquery'), '1.0.0', true);
        wp_enqueue_style('fcd-edit-history', plugin_dir_url(__FILE__) . 'fcd-edit-history.css', array(), '1.0.0');
        
        // This makes the AJAX URL and nonce available to our inline script in the footer.
        wp_localize_script('fcd-edit-history', 'fcd_edit_history', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('fcd_edit_history_nonce')
        ));
    }
    
    // 3. Load scripts that are ONLY for Fact Checkers.
    if (current_user_can('fact_checker')) {
        wp_enqueue_script('fcd-terms-modal', plugin_dir_url(__FILE__) . 'terms-modal.js', array('jquery'), '1.0.0', true);
        wp_enqueue_script('fcd-admin', plugin_dir_url(__FILE__) . 'fcd-admin.js', array('jquery', 'fcd-confirmation-modal'), '1.0.0', true);
        
        wp_localize_script('fcd-terms-modal', 'fcdTermsData', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('fcd_terms_nonce'),
            'isFactChecker' => current_user_can('fact_checker'),
            'showSuccessMessage' => true
        ));
        
        wp_localize_script('fcd-admin', 'fcd_ajax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('fcd_admin_nonce')
        ));
        
        // Inline script for polling can remain as it's specific to the fact-checker's experience.
        wp_add_inline_script('jquery-core', '
            jQuery(document).ready(function($) {
                function pollNotifications() {
                    $.post(ajaxurl, { action: "fcd_get_notifications" }, function(response) {
                        if (response.success && response.data.length > 0) {
                            var count = response.data.length;
                            $(".update-plugins .plugin-count").text(count);
                            if (Notification.permission === "granted") {
                                var latest = response.data[0];
                                new Notification("Fact Checker Update", {
                                    body: latest.message,
                                    icon: "/wp-admin/images/wordpress-logo.svg"
                                });
                            }
                        }
                    });
                }
                setInterval(pollNotifications, 30000);
                if (Notification.permission === "default") { Notification.requestPermission(); }
                if (window.location.href.indexOf("fact_checker_dashboard") > -1) {
                    $.post(ajaxurl, { action: "fcd_mark_notifications_read" });
                }
            });
        ');
    }
    
    // Include confirmation modal HTML in admin footer for all users who might see it
    if(current_user_can('edit_posts')) {
        add_action('admin_footer', function() {
            if (file_exists(plugin_dir_path(__FILE__) . 'modal-confirmation.php')) {
                include plugin_dir_path(__FILE__) . 'modal-confirmation.php';
            }
        });
    }
});


// AJAX handler for loading terms modal
add_action('wp_ajax_fcd_load_terms_modal', function() {
    if (!current_user_can('fact_checker')) {
        wp_send_json_error('Unauthorized');
    }
    
    check_ajax_referer('fcd_terms_nonce', 'nonce');
    
    ob_start();
    include plugin_dir_path(__FILE__) . 'modal-terms.php';
    $html = ob_get_clean();
    
    wp_send_json_success(array('html' => $html));
});


// AJAX handler for checking terms status
add_action('wp_ajax_fcd_check_terms_status', function() {
    if (!current_user_can('fact_checker')) {
        wp_send_json_error('Unauthorized');
    }
    
    check_ajax_referer('fcd_terms_nonce', 'nonce');
    
    $user_id = get_current_user_id();
    $has_agreed = get_user_meta($user_id, 'fcd_terms_agreed', true);
    
    wp_send_json_success(array(
        'has_agreed' => (bool)$has_agreed
    ));
});

// AJAX handler for terms agreement
add_action('wp_ajax_fcd_agree_to_terms', function() {
    if (!current_user_can('fact_checker')) {
        wp_send_json_error('Unauthorized');
    }
    
    check_ajax_referer('fcd_terms_nonce', 'nonce');
    
    $user_id = get_current_user_id();
    update_user_meta($user_id, 'fcd_terms_agreed', true);
    update_user_meta($user_id, 'fcd_terms_agreed_date', current_time('mysql'));
    
    wp_send_json_success('Terms agreed');
});

// --- MODIFIED: JAVASCRIPT-DRIVEN TERMS AGREEMENT SYSTEM ---
add_action('admin_init', function() {
    if (current_user_can('fact_checker') && !defined('DOING_AJAX')) {
        $user_id = get_current_user_id();
        $has_agreed = get_user_meta($user_id, 'fcd_terms_agreed', true);
        
        // Skip check for certain pages
        $current_page = isset($_GET['page']) ? $_GET['page'] : '';
        $skip_pages = array('fact_check_review');
        
        // Only trigger modal if user hasn't agreed AND is on a relevant page
        // The actual modal display is handled by JavaScript for better UX
        if (!$has_agreed && !in_array($current_page, $skip_pages)) {
            // JavaScript will automatically show the modal via terms-modal.js
        }
    }
});

// Add terms agreement status to user profile
add_action('show_user_profile', 'fcd_add_terms_agreement_to_profile');
add_action('edit_user_profile', 'fcd_add_terms_agreement_to_profile');

function fcd_add_terms_agreement_to_profile($user) {
    if (!current_user_can('manage_options') && !current_user_can('fact_checker')) {
        return;
    }
    
    $has_agreed = get_user_meta($user->ID, 'fcd_terms_agreed', true);
    $agreed_date = get_user_meta($user->ID, 'fcd_terms_agreed_date', true);
    ?>
    <h3>Fact Checker Terms Agreement</h3>
    <table class="form-table">
        <tr>
            <th>Terms Agreement Status</th>
            <td>
                <?php if ($has_agreed): ?>
                    <span style="color: #46b450; font-weight: bold;">✓ Agreed</span>
                    <?php if ($agreed_date): ?>
                        <br><small>Agreed on: <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($agreed_date))); ?></small>
                    <?php endif; ?>
                <?php else: ?>
                    <span style="color: #dc3232; font-weight: bold;">✗ Not Agreed</span>
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <?php
}


// --- FRONT-END ICON BADGE FOR APPROVED POSTS ---

/**
 * Appends a "Fact-Checked" icon badge to the post title on single post pages.
 */
function fcd_display_fact_check_badge_on_title($title, $id = null) {
    if (is_single($id) && in_the_loop() && is_main_query() && get_post_type($id) === 'post') {
        
        $review_requests = get_posts([
            'post_type'      => 'review_request',
            'post_status'    => 'completed',
            'posts_per_page' => 1,
            'meta_query'     => [
                [
                    'key'     => '_original_post_id',
                    'value'   => $id,
                    'compare' => '=',
                ],
            ],
            'orderby'        => 'modified',
            'order'          => 'DESC'
        ]);

        if (!empty($review_requests)) {
            $review_request = $review_requests[0];
            $decision = get_post_meta($review_request->ID, '_fact_check_decision', true);

            if ($decision === 'approved') {
                $badge_html = ' <span class="fact-check-icon-badge" title="Fact-Checked & Approved">';
                $title .= $badge_html;
            }
        }
    }
    
    return $title;
}
add_filter('the_title', 'fcd_display_fact_check_badge_on_title', 10, 2);


/**
 * Injects the necessary CSS styles for the fact-check icon badge.
 */
function fcd_add_badge_styles() {
    if (is_single() && get_post_type() === 'post') {
        echo '
        <style>
            .fact-check-icon-badge {
                display: inline-block;
                vertical-align: middle;
                width: 24px;
                height: 24px;
                margin-left: 8px;
                cursor: help;
                position: relative;
            }
            .fact-check-icon-badge svg {
                width: 100%;
                height: 100%;
                display: block;
            }
            .fact-check-icon-badge::after {
                content: "";
                position: absolute;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background-image: url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\'%3E%3Cpath d=\'M12 2L3 7V11C3 16.55 6.84 21.74 12 23C17.16 21.74 21 16.55 21 11V7L12 2Z\' fill=\'%232563eb\' stroke=\'%231d4ed8\' stroke-width=\'1.5\'/%3E%3Cpath d=\'M9 12L11 14L15 10\' stroke=\'white\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\' fill=\'none\'/%3E%3C/svg%3E");
                background-size: contain;
                background-repeat: no-repeat;
                background-position: center;
                pointer-events: none;
            }
        </style>';
    }
}
add_action('wp_head', 'fcd_add_badge_styles');

?>
