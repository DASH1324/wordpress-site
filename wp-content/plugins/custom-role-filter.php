<?php
/**
 * Plugin Name: Custom Role Filter
 * Description: A simple plugin to filter out specific user roles from the dropdown in the Add User screen.
 * Version: 1.0
 * Author: Your Name
 */

function filter_user_roles( $roles ) {
    // Remove specific roles
    unset( $roles['backwpup_helper'] );
    unset( $roles['backwpup_check'] );
    unset( $roles['backwpup_admin'] );

    return $roles;
}
add_filter( 'editable_roles', 'filter_user_roles' );
?>
