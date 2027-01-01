<?php declare(strict_types=1);

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

$define = static function (string $name, mixed $value): void {
    if (!\defined($name)) {
        \define($name, $value);
    }
};

$define('_CO_MTOOLS_RECORD_OVERVIEW', 'Overview');
$define('_CO_MTOOLS_RECORD_PERMISSIONS', 'Permissions');
$define('_CO_MTOOLS_RECORD_ABOUT', 'About');
$define('_CO_MTOOLS_RECORD_ALL', 'All');
$define('_CO_MTOOLS_RECORD_ADD', 'Add');
$define('_CO_MTOOLS_RECORD_ADD_RECORD', 'Add: %s');
$define('_CO_MTOOLS_RECORD_EDIT_RECORD', 'Edit: %s');
$define('_CO_MTOOLS_RECORD_SAVED', 'Saved.');
$define('_CO_MTOOLS_RECORD_NOT_SAVED', 'Not everything could be saved.');
$define('_CO_MTOOLS_RECORD_DELETED', 'Deleted.');
$define('_CO_MTOOLS_RECORD_NOT_DELETED', 'The record could not be deleted.');
$define('_CO_MTOOLS_RECORD_NOT_FOUND', 'This record does not exist or is not public.');
$define('_CO_MTOOLS_RECORD_CONFIRM_DELETE', 'Delete "%s"? This cannot be undone.');
$define('_CO_MTOOLS_RECORD_STILL_LINKED', '"%s" cannot be deleted because %d other records link to it.');
$define('_CO_MTOOLS_RECORD_EMPTY', 'Nothing here yet.');
$define('_CO_MTOOLS_RECORD_EXPIRED', 'This form was open for too long. Please send it again.');
$define('_CO_MTOOLS_RECORD_REQUIRED', '%s: please enter a value.');
$define('_CO_MTOOLS_RECORD_INVALID', '%s: this value is not valid.');
$define('_CO_MTOOLS_RECORD_TOO_SHORT', '%s: please enter at least %d characters.');
$define('_CO_MTOOLS_RECORD_RANGE', '%s: please enter a number from %s to %s.');
$define('_CO_MTOOLS_RECORD_END_FIRST', '%s must not be before %s.');
$define('_CO_MTOOLS_RECORD_BUSY', 'Somebody else is saving at this moment. Please try again.');
$define('_CO_MTOOLS_RECORD_TABLE_CREATED', 'New table: %s');
$define('_CO_MTOOLS_RECORD_COLUMN_ADDED', 'New column in %s: %s');
$define('_CO_MTOOLS_RECORD_INDEX_ADDED', 'New index in %s: %s');
$define('_CO_MTOOLS_RECORD_RIGHTS_FIRST', 'This module has rights for each kind of record now. They start as after a new installation. Please look at the page Permissions.');
$define('_CO_MTOOLS_RECORD_VALUES_COPIED', '%s: the values of %s were copied to %s. The old column stays.');
$define('_CO_MTOOLS_RECORD_OLD_OPTIONAL', '%s: the old column %s may now be empty, so that new records can be saved.');
$define('_CO_MTOOLS_RECORD_TABLE_FAILED', 'The database refused this change (%s):');
$define('_CO_MTOOLS_RECORD_COLUMN_DIFFERS', '%s: the column %s is "%s" and differs from the plan. It was not changed. Make a backup, and then run this if you want the change:');
$define('_CO_MTOOLS_RECORD_COLUMN_LEFT', '%s: the column %s is no longer in the plan. It was not deleted, but new records need a value for it. Run this to allow records without one:');
$define('_CO_MTOOLS_RECORD_UNKNOWN', '%s: the chosen record does not exist.');
$define('_CO_MTOOLS_RECORD_RIGHTS_HINT', 'Webmasters and administrators of this module always have every right.');
$define('_CO_MTOOLS_RECORD_WAITING', 'Waiting for review');
$define('_CO_MTOOLS_RECORD_WAITING_FOR', '%s waiting for review');
$define('_CO_MTOOLS_RECORD_WAITING_SAVED', 'Thank you. Your entry is saved and will be visible after a review.');
$define('_CO_MTOOLS_RECORD_APPROVE', 'Approve');
$define('_CO_MTOOLS_RECORD_MOST_READ', 'Most read');
$define('_CO_MTOOLS_RECORD_NO_READS', 'Nobody has read anything yet.');
$define('_CO_MTOOLS_RECORD_FOLDER_READY', 'The folder for uploads can be written.');
$define('_CO_MTOOLS_RECORD_FOLDER_CLOSED', 'The folder for uploads cannot be written: %s');
$define('_CO_MTOOLS_RECORD_TAGS', 'Tags');
$define('_CO_MTOOLS_RECORD_PICTURE_KEEP', 'Keep this picture');
$define('_CO_MTOOLS_RECORD_PICTURE_FILE', 'Upload from your computer');
$define('_CO_MTOOLS_RECORD_PICTURE_WEB', 'Address of a picture on the web');
$define('_CO_MTOOLS_RECORD_PICTURE_MANAGER', 'Choose from the image manager');
$define('_CO_MTOOLS_RECORD_PICTURE_NONE', 'No picture');
$define('_CO_MTOOLS_RECORD_PICTURE_COPY', 'Save a copy on this site');
$define('_CO_MTOOLS_RECORD_PICTURE_LIVE', 'Without a copy, each page loads the picture from the other site. It disappears when it is deleted there.');
$define('_CO_MTOOLS_RECORD_PICTURE_OPEN', 'Open the image manager');
$define('_CO_MTOOLS_RECORD_PICTURE_WINDOW', 'The browser did not open the window. Please allow pop-up windows for this site.');
$define('_CO_MTOOLS_RECORD_PICTURE_ADDRESS', '%s: please enter a whole address that begins with https://');
$define('_CO_MTOOLS_RECORD_PICTURE_NOT_COPIED', '%s: the picture could not be copied. It has to be a JPEG, PNG, GIF or WebP file on a public site, up to 5 MB. You can also use it without a copy.');
$define('_CO_MTOOLS_RECORD_PICTURE_TOO_LONG', '%s: this address has more than %d characters. Please save a copy on this site instead.');
$define('_CO_MTOOLS_RECORD_PICTURE_CHOOSE', '%s: please choose a picture in the image manager.');
$define('_CO_MTOOLS_RECORD_RIGHT_VIEW', 'View');
$define('_CO_MTOOLS_RECORD_RIGHT_SUBMIT', 'Submit');
$define('_CO_MTOOLS_RECORD_RIGHT_EDIT', 'Edit');
$define('_CO_MTOOLS_RECORD_RIGHT_DELETE', 'Delete');
