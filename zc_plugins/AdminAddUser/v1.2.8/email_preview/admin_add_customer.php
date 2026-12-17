<?php
/**
 * Admin Add Customer -- the e-mails this plugin sends, for Preview Email.
 *
 * Preview Email (Tools > Preview Email) reads every installed plugin's
 * <version>/email_preview/*.php. Each entry below builds its e-mail with the
 * same method the plugin sends it with; only the values are samples, so what
 * the store owner previews is the real e-mail:
 *
 *   admin_add_user_welcome              addCustomers::composeWelcomeEmail()
 *   admin_add_user_welcome_store_copy   addCustomers::composeWelcomeStoreCopy()
 *   admin_add_user_new_link             addCustomersActivation::composeNewLinkEmail()
 *
 * Every zen_mail() call in the plugin is marked "Preview Email: <key>", and a
 * harness checks that each key is defined here and each definition is sent.
 *
 * admin_add_user_welcome is deliberately the key Preview Email's own bundled
 * definition for this plugin uses (it rebuilt the welcome e-mail by hand
 * before the plugin could describe itself). A plugin's definition replaces a
 * bundled one with the same key, so the store sees one entry: the real e-mail.
 *
 * @package  Admin Add Customer
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

// Guarded: this file can be included more than once, and on a version upgrade
// a class may already have been loaded from the other version folder.
if (!class_exists('addCustomersActivation', false)) {
    require_once dirname(__DIR__) . '/catalog/includes/classes/addCustomersActivation.php';
}
if (!class_exists('addCustomers', false)) {
    require_once dirname(__DIR__) . '/admin/includes/classes/addCustomers.php';
}

if (!function_exists('aac_preview_load_text')) {
    /**
     * The storefront text the new-link e-mail is written in. Preview Email's
     * own loader is used when it is there; otherwise the English file is read
     * directly.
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

if (!function_exists('aac_preview_load_admin_text')) {
    /**
     * The admin text the welcome e-mail is written in (the Add Customer(s)
     * page's own language file), loaded the same two ways.
     */
    function aac_preview_load_admin_text()
    {
        if (function_exists('preview_email_load_plugin_language')) {
            preview_email_load_plugin_language('AdminAddUser', 'admin/includes/languages/', 'add_customers');
        }
        if (defined('EMAIL_ACTIVATION_HEADER')) {
            return;
        }
        $define = require dirname(__DIR__) . '/admin/includes/languages/english/lang.add_customers.php';
        foreach ((array)$define as $key => $value) {
            if (!defined($key)) {
                define($key, $value);
            }
        }
    }
}

if (!function_exists('aac_preview_customer')) {
    /**
     * A recent customer's name and address when Preview Email has one, a
     * sample otherwise.
     */
    function aac_preview_customer()
    {
        $customer = function_exists('preview_email_sample_customer') ? preview_email_sample_customer() : [];
        if (trim((string)($customer['email'] ?? '')) === '') {
            $customer = ['firstname' => 'Sample', 'lastname' => 'Customer', 'name' => 'Sample Customer', 'email' => 'sample.customer@example.com'];
        }
        $customer += ['firstname' => 'Sample', 'lastname' => 'Customer'];
        $customer['name'] = trim((string)($customer['name'] ?? ($customer['firstname'] . ' ' . $customer['lastname'])));

        return $customer;
    }
}

if (!function_exists('aac_preview_link')) {
    /** A sample activation link on this store. */
    function aac_preview_link()
    {
        return (defined('HTTP_SERVER') ? HTTP_SERVER : 'https://www.example.com')
            . (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/')
            . 'index.php?main_page=admin_add_user_activate&token=' . str_repeat('0123456789abcdef', 4);
    }
}

if (!function_exists('aac_preview_welcome')) {
    /**
     * The welcome e-mail for a sample customer with a pricing group and a
     * wholesale level, so the summary section shows. The header image is the
     * store's real one, if it has uploaded one.
     *
     * @return array{0: array, 1: array, 2: string} the composed e-mail, the customer, the sample password
     */
    function aac_preview_welcome()
    {
        aac_preview_load_admin_text();
        $customer = aac_preview_customer();
        $password = 'Sample7Pw';
        $helper = new addCustomers();
        $mail = addCustomers::composeWelcomeEmail([
            'gender' => '',
            'firstname' => (string)$customer['firstname'],
            'lastname' => (string)$customer['lastname'],
            'header_image_url' => $helper->getHeaderImageUrl(),
            'group_label' => sprintf(EMAIL_GROUP_DISCOUNT_LABEL, 'Sample Group', 10),
            'wholesale' => true,
            'coupon' => null,
            'gift' => null,
            'activation_link' => aac_preview_link(),
            'password' => $password,
        ]);

        return [$mail, $customer, $password];
    }
}

return [
    [
        'key' => 'admin_add_user_welcome',
        'group' => 'Admin Add Customer',
        'sort' => 10,
        'label' => 'Welcome With Activation Link',
        'describe' => 'Sent to every customer added from Customers > Add Customer(s), and again from Resend the Activation E-Mail: the greeting, what was assigned to them, the activation link and their password.',
        'module' => 'welcome',
        'page_base' => 'add_customers',
        'build' => static function (array $def): array {
            list($mail, $customer) = aac_preview_welcome();

            return [
                'subject' => $mail['subject'],
                'text' => $mail['text'],
                'block' => $mail['block'],
                'to_name' => (string)$customer['name'],
                'to_email' => (string)$customer['email'],
                'notes' => [
                    'The pricing group, wholesale line, link and password are samples; the link will not activate anything.',
                    'A new-signup gift certificate, when the store gives one, adds its own section to the real e-mail.',
                ],
            ];
        },
    ],
    [
        'key' => 'admin_add_user_welcome_store_copy',
        'group' => 'Admin Add Customer',
        'sort' => 15,
        'label' => 'Welcome With Activation Link, Store Copy',
        'describe' => 'Sent to the Send Copy of Create Account E-Mails To address when that setting is on: the same e-mail with the password masked and the office-use details added to the text.',
        'module' => 'welcome_extra',
        'page_base' => 'add_customers',
        'build' => static function (array $def): array {
            list($mail, $customer, $password) = aac_preview_welcome();
            $extra = function_exists('email_collect_extra_info')
                ? addCustomers::welcomeStoreCopyExtraInfo((string)$customer['name'], (string)$customer['email'])
                : ['TEXT' => '', 'HTML' => ''];
            $copy = addCustomers::composeWelcomeStoreCopy($mail, $password, $extra);

            return [
                'subject' => $copy['subject'],
                'text' => $copy['text'],
                'block' => $copy['block'],
                'to_name' => defined('STORE_NAME') ? STORE_NAME : 'Store',
                'to_email' => (defined('SEND_EXTRA_CREATE_ACCOUNT_EMAILS_TO') && SEND_EXTRA_CREATE_ACCOUNT_EMAILS_TO !== '') ? SEND_EXTRA_CREATE_ACCOUNT_EMAILS_TO : (defined('STORE_OWNER_EMAIL_ADDRESS') ? STORE_OWNER_EMAIL_ADDRESS : 'owner@example.com'),
                'notes' => ['Only sent when Send Copy of Create Account E-Mails To is turned on.'],
            ];
        },
    ],
    [
        'key' => 'admin_add_user_new_link',
        'group' => 'Admin Add Customer',
        'sort' => 20,
        'label' => 'New Activation Link',
        'describe' => 'Sent when a customer added from the admin signs in before activating their account and presses E-Mail Me a New Link. It carries a fresh activation link and replaces the earlier one; the password is not changed.',
        'module' => 'default',
        'page_base' => 'admin_add_user_activate',
        'build' => static function (array $def): array {
            aac_preview_load_text();
            $customer = aac_preview_customer();
            $store = defined('STORE_NAME') ? STORE_NAME : 'Store';
            $mail = addCustomersActivation::composeNewLinkEmail($store, aac_preview_link(), addCustomersActivation::LINK_HOURS);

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
