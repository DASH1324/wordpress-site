jQuery(document).ready(function($) {
    $('.start-btn').on('click', function() {
        var postId = $(this).data('id'); // Get the post ID from the button's data attribute
        $.post(ajaxurl, {                 // Send an AJAX POST request
            action: 'fcd_set_in_progress', // This matches the PHP AJAX handler
            post_id: postId                // Send the post ID
        });
    });
});
