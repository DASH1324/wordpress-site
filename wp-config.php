<?php

/** WP 2FA plugin data encryption key. For more information please visit melapress.com */
define('WP_CACHE', true);
define( 'WPCACHEHOME', 'C:\xampp\htdocs\wordpress\wp-content\plugins\wp-super-cache/' );
define( 'WP2FA_ENCRYPT_KEY', 'zCCe4nPapha9JwQML+fhhg==' );

/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the website, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * ABSPATH
 *
 * @link https://developer.wordpress.org/advanced-administration/wordpress/wp-config/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'wordpress_db' );

/** Database username */
define( 'DB_USER', 'root' );

/** Database password */
define( 'DB_PASSWORD', '' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8mb4' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define( 'AUTH_KEY',         'FGqhBr]RO.E~E)kUn+|m2$0:B0?i5rgHcrU<}&PaF2;]E02Su+,hq0zB7)|&VQY[' );
define( 'SECURE_AUTH_KEY',  'Z}21<,ImFk&PAP3xZ:q@y> f>bLegn>t,gt(Nd/K7S.3#]gCDl^i1aCPPB}qtC[V' );
define( 'LOGGED_IN_KEY',    'VUUw7P=>IftNz:j@]o#W,1%3uU(fZPZ3dzS7wMb##c}l>bVGv?E8M.oXlGD1h{yx' );
define( 'NONCE_KEY',        'f/dMa[-`ZKk1c.%%}{9KXBUS=&|_Y-hUWgk9E)@$e.=Y=4*b?|jLvWqEn.P2Hm^x' );
define( 'AUTH_SALT',        '#=U1v8E.opdZ}hqlGw5bRp4wY*tKvcK./*voBlq$WQ@9v=h[7]mkxk&@[Erufk0a' );
define( 'SECURE_AUTH_SALT', 'tdjua %ERPyy)!EM/^+u+tm_qROEcu`~NVmgHiiTQ/b9uOUq]1:i,s,B$y9-pf_r' );
define( 'LOGGED_IN_SALT',   '%,KN75iPs>)M~>o:e<k+D5y5%mMe.pa`NRT1auUo]g6wlOo%[*9K25BU:}+E/vUv' );
define( 'NONCE_SALT',       '-N!H98j@-8he)%[U u0j8PdZlj~s.ALz}q!Wzs]k-1=@`7)-$nhpTO)lhy:b/+o4' );

/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 *
 * At the installation time, database tables are created with the specified prefix.
 * Changing this value after WordPress is installed will make your site think
 * it has not been installed.
 *
 * @link https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#table-prefix
 */
$table_prefix = 'wp_';

/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/
 */
define( 'WP_DEBUG', false ); // This is the correct setting for a live or fixed site.

/* Add any custom values between this line and the "stop editing" line. */



/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';