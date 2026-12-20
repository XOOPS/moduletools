<?php

declare(strict_types=1);

foreach ([
    'BREADCRUMB' => 'Breadcrumb',
    'CONTROL_PANEL' => 'Control panel',
    'SEARCH' => 'Search',
    'MODULE_PAGES' => 'Module pages',
    'MORE' => 'More',
    'SEARCH_ADMIN' => 'Search administration',
    'SEARCH_SCOPE' => 'Search pages, items and settings',
    'CLOSE' => 'Close',
    'NEEDS_ATTENTION' => 'Needs attention',
    'CAUGHT_UP' => 'You’re all caught up.',
    'KEY_NUMBERS' => 'Key numbers',
    'RECENT_ACTIVITY' => 'Recent activity',
    'NO_ACTIVITY' => 'No recent activity.',
    'HEALTH' => 'Health',
    'ALL_PAGES' => 'All pages',
    'LOOK' => 'Admin look',
    'LOOK_DESC' => 'Modern uses the module workspace. Classic uses the standard XOOPS administration layout.',
    'LOOK_ALL' => 'Use this look for every module',
    'LOOK_MODULES' => 'Modules with an Admin look preference',
    'MODERN' => 'Modern',
    'CLASSIC' => 'Classic',
    'SHORTCUTS' => 'Keyboard shortcuts in lists',
    'SHORTCUTS_DESC' => 'Enable single-key shortcuts when a list row has focus. Ctrl+K always opens search when the editor does not handle it.',
    'SAVED' => 'Saved the admin look for %1$d of %2$d modules.',
    'CONFIRM' => 'Confirm change',
    'SAVED_VIEWS' => 'Saved views',
    'APPLY' => 'Apply',
    'SELECTED' => '%s selected',
    'ACTION' => 'Action',
    'CHOOSE_ACTION' => 'Choose action',
    'REVIEW' => 'Review',
    'CLEAR_SELECTION' => 'Clear selection',
    'SELECT_VISIBLE' => 'Select visible rows',
    'ACTIONS' => 'Actions',
    'SELECT_ROW' => 'Select %s',
    'ROW_ACTIONS' => 'Actions for %s',
    'ACTION_FOR_ROW' => '%1$s: %2$s',
    'UNAVAILABLE' => 'Unavailable for this record.',
    'NO_RECORDS' => 'No matching records.',
    'SEARCHING' => 'Searching…',
    'NO_MATCHES' => 'No matches.',
    'SEARCH_UNAVAILABLE' => 'Search is unavailable.',
    'ACTION_UNAVAILABLE' => '%s is unavailable.',
    'NO_CHANGES' => 'No unsaved changes',
    'UNSAVED_CHANGES' => 'Unsaved changes',
    'SAVE' => 'Save',
    'SHORTCUT_HELP_TITLE' => 'Keyboard shortcuts',
    'SHORTCUT_HELP' => 'Press J or K to move between rows and X to select a row. Available action keys appear in the action tooltips. Ctrl+K opens search when the editor does not handle it.',
] as $key => $label) {
    $name = '_AM_MODULETOOLS_ADMIN_' . $key;
    if (!defined($name)) {
        define($name, $label);
    }
}
