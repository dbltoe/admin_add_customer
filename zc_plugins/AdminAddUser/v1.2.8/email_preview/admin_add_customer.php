<?php
/**
 * Admin Add Customer -- the "new activation link" e-mail, for Preview Email.
 *
 * Preview Email (Tools > Preview Email) reads every installed plugin's
 * <version>/email_preview/*.php. The entry below builds its e-mail with the
 * same method the storefront sends it with
 * (addCustomersActivation::composeNewLinkEmail); only the link is a sample.
 *
 * The zen_mail() call that sends this e-mail is marked
 * "Preview Email: aac_new_activation_link".
 *
 * @package  Admin Add Customer
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

// Guarded: this file can be included more than once, and on a version upgrade
// the class may already have been loaded from the other version folder.
if (!class_exists('addCustomersActivation', false)) {
    require_once dirname(__DIR__) . '/catalog/includes/classes/addCustomersActivation.php';
}

if (!function_exists('aac_preview_load_text')) {
    /**
     * The storefront text the e-mail is written in. Preview Email's own loader
     * is used when it is there; otherwise the English file is read directly.
     */
    function aac_preview_load_text()
    {
        if (function_exists('preview_email_load_plugin_language')) {
            preview_email_load_plugin_language('AdminAddUser', 'catalog/includes/languages/', 'aac_pending_notice', 'extra_definitions');
        }
        if (defined('AAC_NEW_LINK_EMAIL_SUBJECT')) {
            return;
        }
        $define = require dirname(__DIR__) . '/catalog/includes/languages/english/extra_definitions/lang.aac_pending_notice.php';
        foreach ((array)$define as $key => $value) {
            if (!defined($key)) {
                define($key, $value);
            }
        }
    }
}

return [
    [
        'key' => 'aac_new_activation_link',
        'group' => 'Admin Add Customer',
        'sort' => 20,
        'label' => 'New Activation Link',
        'describe' => 'Sent when a customer added from the admin signs in before activating their account and presses E-Mail Me a New Link. It carries a fresh activation link and replaces the earlier one; the password is not changed.',
        'module' => 'default',
        'page_base' => 'admin_add_user_activate',
        'build' => static function (array $def): array {
            aac_preview_load_text();
            $customer = function_exists('preview_email_sample_customer') ? preview_email_sample_customer() : [];
            if (trim((string)($customer['email'] ?? '')) === '') {
                $customer = ['name' => 'Sample Customer', 'email' => 'sample.customer@example.com'];
            }
            $store = defined('STORE_NAME') ? STORE_NAME : 'Store';
            $link = (defined('HTTP_SERVER') ? HTTP_SERVER : 'https://www.example.com')
                . (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/')
                . 'index.php?main_page=admin_add_user_activate&token=' . str_repeat('0123456789abcdef', 4);
            $mail = addCustomersActivation::composeNewLinkEmail($store, $link, addCustomersActivation::LINK_HOURS);

            return [
                'subject' => $mail['subject'],
                'text' => $mail['text'],
                'block' => ['EMAIL_MESSAGE_HTML' => $mail['html']],
                'to_name' => (string)$customer['name'],
                'to_email' => (string)$customer['email'],
                'notes' => ['The link is a sample and will not activate anything.'],
            ];
        },
    ],
];
