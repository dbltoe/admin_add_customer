<?php
/**
 * @package Admin Add Customer
 * @subpackage plugins
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */
// -----
// Storefront text for includes/classes/observers/auto.aac_pending_notice.php: the notice a
// customer added from the admin sees until they open their activation link, and the e-mail
// its "E-Mail Me a New Link" button sends.
//
// In both notices %s is the customer's e-mail address. In the e-mail, the %s in the subject
// and the intro is the store's name, and %d in the closing is the number of hours a link
// works.
//
$define = [
    'AAC_PENDING_NOTICE' => 'Your account isn\'t active yet. To activate it, please open the link in the welcome email we sent to %s.',
    'AAC_PENDING_NOTICE_SENT' => 'We emailed an activation link to %s a few minutes ago. Please open it to activate your account. If you don\'t see it, check your spam folder.',
    'AAC_PENDING_BUTTON' => 'E-Mail Me a New Link',

    'AAC_NEW_LINK_EMAIL_SUBJECT' => 'Your new activation link for %s',
    'AAC_NEW_LINK_EMAIL_INTRO' => 'Here\'s a new link to activate your account at %s:',
    'AAC_NEW_LINK_EMAIL_CLOSING' => 'This link works for %d hours and replaces any link we sent you before. Your password hasn\'t changed.',
];

return $define;
