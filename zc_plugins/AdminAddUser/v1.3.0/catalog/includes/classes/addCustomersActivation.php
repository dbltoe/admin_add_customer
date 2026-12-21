<?php
/**
 * @package Admin Add Customer
 * @subpackage plugins
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 * @version $Id: addCustomersActivation.php 2026-12-17 dbltoe $
 */
// -----
// Catalog-side counterpart to admin/includes/classes/addCustomers.php. Admin and catalog are
// separate execution contexts in Zen Cart - each has its own includes/classes/ tree, and
// there's no supported way to load one side's classes from the other - so this duplicates
// just the handful of methods the activation landing page needs, rather than depending on the
// admin-side class.
//
// This class used to also validate/apply a completion form (gender, DOB, company, address,
// etc.). That form and its catalog template were dropped: activation now happens immediately
// on a valid token click, and the customer is sent to log in and use Zen Cart's own account/
// address-book pages for everything else - those already handle every one of those fields,
// with zero plugin code or catalog-template involvement.
//
class addCustomersActivation extends base
{
    // -----
    // Mirrors addCustomers::AUTH_OK on the admin side.
    //
    protected const AUTH_OK = 0;

    // -----
    // Mirrors addCustomers::AUTH_NO_PURCHASE on the admin side: the pending state every
    // account this plugin creates starts in.
    //
    protected const AUTH_NO_PURCHASE = 3;

    // -----
    // How long an activation link works, and how long a customer waits before the storefront
    // will mail them another one.
    //
    public const LINK_HOURS = 24;
    public const RESEND_WAIT_MINUTES = 5;

    /** @var bool|null whether customers.activation_required exists; null until asked */
    protected $activationColumn = null;

    // -----
    // Looks up a pending customer + their assigned coupon by the token from the emailed
    // activation link. $max_age_hours bounds how old an unused token can be before it's
    // treated as expired (independent of core's own, v2.2.0-only, activation-token system).
    //
    public function getPendingCustomerByToken($token, $max_age_hours = self::LINK_HOURS)
    {
        global $db;

        $result = $db->Execute(
            "SELECT t.customers_id, t.coupon_id, t.created_at, c.customers_group_pricing, c.customers_whole
               FROM " . TABLE_ADMIN_ADD_USER_TOKENS . " t
                    INNER JOIN " . TABLE_CUSTOMERS . " c
                        ON c.customers_id = t.customers_id
              WHERE t.token = '" . zen_db_input($token) . "'
                AND t.created_at >= DATE_SUB(now(), INTERVAL " . (int)$max_age_hours . " HOUR)
              LIMIT 1"
        );
        return (!$result->EOF) ? $result->fields : false;
    }

    public function getAssignedCoupon($coupon_id)
    {
        global $db;

        $coupon_id = (int)$coupon_id;
        if ($coupon_id === 0) {
            return false;
        }
        $coupon = $db->Execute(
            "SELECT c.coupon_code, c.uses_per_coupon, c.uses_per_user, cd.coupon_description
               FROM " . TABLE_COUPONS . " c
                    LEFT JOIN " . TABLE_COUPONS_DESCRIPTION . " cd
                        ON cd.coupon_id = c.coupon_id
                       AND cd.language_id = " . (int)$_SESSION['languages_id'] . "
              WHERE c.coupon_id = " . $coupon_id . "
              LIMIT 1"
        );
        return (!$coupon->EOF) ? $coupon->fields : false;
    }

    public function getGroupName($group_id)
    {
        global $db;

        $group_id = (int)$group_id;
        if ($group_id === 0) {
            return '';
        }
        $group = $db->Execute(
            "SELECT group_name, group_percentage
               FROM " . TABLE_GROUP_PRICING . "
              WHERE group_id = " . $group_id . "
              LIMIT 1"
        );
        if ($group->EOF) {
            return '';
        }
        return sprintf(TEXT_GROUP_DISCOUNT_LABEL, $group->fields['group_name'], (int)$group->fields['group_percentage']);
    }

    // -----
    // Validates and consumes the token from the activation link: flips the customer to fully
    // authorized and deletes the token row. Returns false if the token doesn't match an
    // outstanding request (already used, or never existed for this customer).
    //
    public function completeActivation($customers_id, $token)
    {
        global $db;

        $customers_id = (int)$customers_id;

        $check = $db->Execute(
            "SELECT token_id
               FROM " . TABLE_ADMIN_ADD_USER_TOKENS . "
              WHERE customers_id = " . $customers_id . "
                AND token = '" . zen_db_input($token) . "'
              LIMIT 1"
        );
        if ($check->EOF) {
            return false;
        }

        // -----
        // Zen Cart v2.2.0 added customers.activation_required, and its login page sends any
        // customer who still carries the flag to the customers_authorization page, approved
        // or not. Through v1.2.7 the flag was left at 1 here, so an activated customer was
        // sent to My Account at every sign-in and lost the page they were heading for.
        //
        $db->Execute(
            "UPDATE " . TABLE_CUSTOMERS . "
                SET customers_authorization = " . self::AUTH_OK . ($this->activationColumnExists() ? ", activation_required = 0" : '') . "
              WHERE customers_id = " . $customers_id . "
              LIMIT 1"
        );
        $db->Execute(
            "DELETE FROM " . TABLE_ADMIN_ADD_USER_TOKENS . "
              WHERE customers_id = " . $customers_id
        );

        return true;
    }

    // -----
    // Zen Cart v2.2.0 added customers.activation_required; v2.0.0 and v2.1.0 don't have it.
    // Looked up once and remembered.
    //
    public function activationColumnExists()
    {
        global $db;

        if ($this->activationColumn === null) {
            $check = $db->Execute(
                "SHOW COLUMNS FROM " . TABLE_CUSTOMERS . " LIKE 'activation_required'"
            );
            $this->activationColumn = !$check->EOF;
        }
        return $this->activationColumn;
    }

    // -----
    // An account approved with v1.2.7 or earlier still carries activation_required = 1 (see
    // completeActivation). Core only gives the flag a meaning while the account is pending,
    // so on an approved account it is cleared. Called when core's login has sent such a customer
    // to the customers_authorization page.
    //
    public function clearStaleActivationFlag($customers_id)
    {
        global $db;

        if (!$this->activationColumnExists()) {
            return;
        }
        $db->Execute(
            "UPDATE " . TABLE_CUSTOMERS . "
                SET activation_required = 0
              WHERE customers_id = " . (int)$customers_id . "
                AND customers_authorization = " . self::AUTH_OK . "
                AND activation_required = 1
              LIMIT 1"
        );
    }

    // -----
    // Is this customer one this plugin created who has not opened their activation link yet?
    // That is: still at the pending authorization the plugin gave them, with a row in the
    // plugin's own token table (the row goes when the link is used, and an expired row still
    // counts). Returns false, or the account's name, e-mail address, newest token row and
    // that row's age in minutes. The age is worked out by the database, whose clock wrote
    // created_at, so a web server in another time zone can't skew it.
    //
    public function getPendingAccount($customers_id)
    {
        global $db;

        $result = $db->Execute(
            "SELECT t.token_id, t.coupon_id, TIMESTAMPDIFF(MINUTE, t.created_at, now()) AS minutes_old,
                    c.customers_firstname, c.customers_lastname, c.customers_email_address
               FROM " . TABLE_ADMIN_ADD_USER_TOKENS . " t
                    INNER JOIN " . TABLE_CUSTOMERS . " c
                        ON c.customers_id = t.customers_id
              WHERE t.customers_id = " . (int)$customers_id . "
                AND c.customers_authorization = " . self::AUTH_NO_PURCHASE . "
              ORDER BY t.token_id DESC
              LIMIT 1"
        );
        return (!$result->EOF) ? $result->fields : false;
    }

    // -----
    // Has a link gone out to this account within the last few minutes? $account is what
    // getPendingAccount() returned.
    //
    public function linkJustSent($account)
    {
        return ((int)$account['minutes_old'] < self::RESEND_WAIT_MINUTES);
    }

    // -----
    // The storefront's "E-Mail Me a New Link": gives a pending account a fresh token in place
    // of the one it had (the assigned coupon stays with the row) and mails the new link. The
    // password is not touched. Returns 'sent', 'wait' when a link went out within the last
    // RESEND_WAIT_MINUTES, or 'none' when the customer is not a pending account of this
    // plugin's.
    //
    // The token row is claimed with a single UPDATE that only succeeds while the row is old
    // enough, so two requests arriving together cannot both send.
    //
    public function sendNewLink($customers_id)
    {
        global $db;

        $customers_id = (int)$customers_id;
        $account = $this->getPendingAccount($customers_id);
        if ($account === false) {
            return 'none';
        }
        if ($this->linkJustSent($account)) {
            return 'wait';
        }

        $token = bin2hex(random_bytes(32));
        $db->Execute(
            "UPDATE " . TABLE_ADMIN_ADD_USER_TOKENS . "
                SET token = '" . zen_db_input($token) . "',
                    created_at = now()
              WHERE token_id = " . (int)$account['token_id'] . "
                AND customers_id = " . $customers_id . "
                AND created_at <= DATE_SUB(now(), INTERVAL " . self::RESEND_WAIT_MINUTES . " MINUTE)"
        );
        if ((int)$db->affectedRows() !== 1) {
            return 'wait';
        }
        // Any older row would be a second working link; the new one replaces them all.
        $db->Execute(
            "DELETE FROM " . TABLE_ADMIN_ADD_USER_TOKENS . "
              WHERE customers_id = " . $customers_id . "
                AND token_id != " . (int)$account['token_id']
        );

        $name = trim($account['customers_firstname'] . ' ' . $account['customers_lastname']);
        $mail = self::composeNewLinkEmail(
            STORE_NAME,
            zen_href_link(FILENAME_ADMIN_ADD_USER_ACTIVATE, 'token=' . $token, 'SSL', false),
            self::LINK_HOURS
        );
        // Preview Email: admin_add_user_new_link
        zen_mail(
            $name,
            $account['customers_email_address'],
            $mail['subject'],
            $mail['text'],
            STORE_NAME,
            EMAIL_FROM,
            ['EMAIL_MESSAGE_HTML' => $mail['html']],
            'default'
        );

        return 'sent';
    }

    // -----
    // The "new activation link" e-mail, built from its three facts and nothing else: no
    // database, no session. sendNewLink() sends exactly what this returns, and the Preview
    // Email definition (email_preview/admin_add_customer.php) calls it with sample values, so
    // the preview is the e-mail. Returns ['subject', 'text', 'html'].
    //
    public static function composeNewLinkEmail($store_name, $link, $hours)
    {
        $intro = sprintf(AAC_NEW_LINK_EMAIL_INTRO, $store_name);
        $closing = sprintf(AAC_NEW_LINK_EMAIL_CLOSING, (int)$hours);
        $link_html = htmlspecialchars($link, ENT_COMPAT, 'UTF-8');

        return [
            'subject' => sprintf(AAC_NEW_LINK_EMAIL_SUBJECT, $store_name),
            'text' => $intro . "\n\n" . $link . "\n\n" . $closing,
            // double_encode off: a store name is saved from the admin already encoded (&amp;).
            'html' => htmlspecialchars($intro, ENT_COMPAT, 'UTF-8', false)
                . '<br><br><a href="' . $link_html . '">' . $link_html . '</a><br><br>'
                . htmlspecialchars($closing, ENT_COMPAT, 'UTF-8', false),
        ];
    }
}
