<?php

// LDraw Config Values

return [
    // The library rebrickable API key
    'rebrickable_api_key' => env('REBRICKABLE_API_KEY'),

    // Directory holding the Rebrickable CSV downloads (.csv or .csv.gz)
    'rebrickable_csv_path' => env('REBRICKABLE_CSV_PATH', storage_path('app/rebrickable-csv/all_downloads')),

    // Rebrickable's archive of every CSV download. Rebrickable allows it to be downloaded at most once per day.
    'rebrickable_csv_url' => env('REBRICKABLE_CSV_URL', 'https://cdn.rebrickable.com/media/downloads/all_downloads.tar.gz'),

    // LDView debug writting to logs
    'ldview_debug' => env('LDVIEW_DEBUG', false),

    // LDView EdgeThickness (0-5, LDView's default is 1) for the colour images in the colour table
    'colour_image_edge_thickness' => (int) env('COLOUR_IMAGE_EDGE_THICKNESS', 3),

    // Enable Part library debug logging
    'library_debug' => env('LIBRARY_DEBUG', false),

    // The LDraw.org Discourse forum. The API key belongs to a forum user (api_username) with no staff rights,
    // who owns linked_users_group (a private group of every forum account linked to a library user, read for
    // their last forum activity) and the groups the library adds members to.
    // Only production writes to the forum. internal_ip, when set, sends API calls to that address over the
    // internal network while still using the public url's hostname and TLS certificate.
    'discourse' => [
        'url' => env('DISCOURSE_URL', 'https://forums.ldraw.org'),
        'api_key' => env('DISCOURSE_API_KEY'),
        'api_username' => env('DISCOURSE_API_USERNAME'),
        'internal_ip' => env('DISCOURSE_INTERNAL_IP'),
        'linked_users_group' => env('DISCOURSE_LINKED_USERS_GROUP', 'library_users'),
    ],

    // Choose between cloudflare disk or local storage
    'archive_disk' => env('ARCHIVE_DISK', 'local'),

    // User names, comma separated in the env value, of accounts only their owners can modify. Not even Super Admins can.
    'protected_users' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROTECTED_USERS', ''))))),

    // Local user Password
    'local_user_password' => env('LOCAL_USER_PASSWORD', null),

    // The committed Inno Setup script template for the Windows installer, filled in for each release.
    // Placeholders: @RELEASE_NAME@ (2026-12), @RELEASE_SHORT@ (2612), @APP_ID@.
    'installer_template' => env('LDRAW_INSTALLER_TEMPLATE', resource_path('installer/LDrawParts.iss')),

    // The installer's Inno Setup AppId GUID, without braces (write AppId={{@APP_ID@} in the template).
    // Kept out of the repository; no script is written without it.
    'installer_app_id' => env('LDRAW_INSTALLER_APP_ID'),

    // External Site URL Stubs
    'external_sites' => [
        'bricklink' => 'https://www.bricklink.com/v2/catalog/catalogitem.page?P=',
        'rebrickable' => 'https://rebrickable.com/parts/',
        'brickowl' => 'https://www.brickowl.com/catalog/',
        'brickset' => 'https://brickset.com/parts/design-'
    ],

    // Check limits
    'check' => [
        'max_point_angle' => 179.9,
        'min_point_angle' => 0.025,
        'coplanar_angle_error' => 3.0,
        'coplanar_angle_warning' => 1.0,
        // Furthest, in LDU, apart that overlapping polygons' planes may be
        'overlap_plane_distance' => 0.001,
        // Depth, in LDU, up to which an overlap is ignored, since rounded coordinates cause slight ones
        'overlap_depth' => 0.01,
        // Furthest, in LDU, apart that a patterned part's surface and its base part's may be to match
        'surface_match_distance' => 0.02,
        // Furthest, in LDU, apart that they may be for the difference to be reported as a minor one
        'surface_minor_distance' => 0.1,
    ],

    // Polygon optimizer limits
    'optimize' => [
        // Furthest, in LDU, a vertex may be from an area's plane for its polygon to join the area
        'plane_distance' => 0.001,
    ],

];
