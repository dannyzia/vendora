<?php
define( 'WP_CACHE', true ); // Added by WP Rocket


/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the
 * installation. You don't have to use the web site, you can
 * copy this file to "wp-config.php" and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * MySQL settings
 * * Secret keys
 * * Database table prefix
 * * ABSPATH
 *
 * @link https://codex.wordpress.org/Editing_wp-config.php
 *
 * @package WordPress
 */

// ** MySQL settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define('DB_NAME', 'wordpress-3531313932aa');

/** MySQL database username */
define('DB_USER', 'wordpress-3531313932aa');

/** MySQL database password */
define('DB_PASSWORD', '62dd870a2992');

/** MySQL hostname */
define('DB_HOST', 'sdb-90.hosting.stackcp.net');

/** Database Charset to use in creating database tables. */
define('DB_CHARSET', 'utf8');

/** The Database Collate type. Don't change this if in doubt. */
define('DB_COLLATE', '');

/**#@+
 * Authentication Unique Keys and Salts.
 *
 * Change these to different unique phrases!
 * You can generate these using the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}
 * You can change these at any point in time to invalidate all existing cookies. This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define('AUTH_KEY',         'Lk0Y8IkvSwIJNTllHHRPaOc7x74CXkqW');
define('SECURE_AUTH_KEY',  'YB7hraTMmd6N+dyuyMUzQwHrbWysfINK');
define('LOGGED_IN_KEY',    'g6z9BBHlTda00EACR2j19f9LfVUKRJBx');
define('NONCE_KEY',        'M1tfOv+KtfpuudsZwX95ye7AufqaKOST');
define('AUTH_SALT',        'BccTWSOUYcSIpCGpK1pPgXT66C14SEfj');
define('SECURE_AUTH_SALT', 'iu29mlFqcAsfOm60fZJYcpDWhs36W1/y');
define('LOGGED_IN_SALT',   'uzyrcldhLotP0Bzh26/d3aqCehCXVtbx');
define('NONCE_SALT',       'pr9ZcsaHI6Rh3jLORNgwX1tmxYt80v9P');
/**#@-*/

/**
 * WordPress Database Table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix  = '3a_';

/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the Codex.
 *
 * @link https://codex.wordpress.org/Debugging_in_WordPress
 */
define('WP_DEBUG', false);

define( 'FS_METHOD', 'direct' );
define( 'DUPLICATOR_AUTH_KEY', 'f`P>QDM]O}bK!U[v8[Uk*8yw<&<%k]!babuIfk}~C*]#z@e]`{N0nt~kj*C$/AfC' );

define('WP_MEMORY_LIMIT', '256M');
define('WP_MAX_MEMORY_LIMIT', '512M');
set_time_limit(300);

/* That's all, stop editing! Happy publishing. */


/* That's all, stop editing! Happy blogging. */

/** Absolute path to the WordPress directory. */
if ( !defined('ABSPATH') )
	define('ABSPATH', dirname(__FILE__) . '/');

/** Sets up WordPress vars and included files. */
require_once(ABSPATH . 'wp-settings.php');
