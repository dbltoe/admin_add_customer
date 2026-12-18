<?php
/**
 * Admin Add Customer -- tells a pending customer why they can't buy yet.
 *
 * Every account the plugin creates is pending until the customer opens the
 * activation link in their welcome e-mail. One who signs in with the e-mailed
 * password instead can browse but not buy, and core says nothing useful about
 * it: on Zen Cart v2.2 through v3.0.0 the Add to Cart button becomes an
 * APPROVAL PENDING link to a page that (with the store's own e-mail activation
 * off) sends them on to My Account with no message; on v2.0 and v2.1 it becomes
 * the plain words APPROVAL PENDING and no page explains them.
 *
 * So, while such a customer is signed in, this observer puts a notice at the
 * top of every page: the account isn't active yet, open the link in the welcome
 * e-mail, and a button that mails a new link. For a few minutes after a link
 * has gone out the notice says so instead and the button is left off, which is
 * also what stops the button being pressed over and over.
 *
 * Nothing about approval changes. The account stays pending until a link is
 * opened; the password is never touched.
 *
 * The work is done in the constructor, on purpose. Core creates the observers
 * (init_observers, step 175) on every storefront page, before the page's own
 * code runs, and the address gate (auto.aac_address_gate.php) holds a customer
 * who has no address yet at the address form. Answering the button's POST
 * here works for that customer too (the gate lets a POST through), and a
 * notice added here is still in place on whichever page ends up being shown.
 * The notice is added to the page being built, never to the session, because a
 * message carried in the session is lost when there are two redirects in a row.
 *
 * One repair rides along. An account activated with v1.2.7 or earlier still
 * carries activation_required = 1 on Zen Cart v2.2+, which makes core's login
 * send it to the customers_authorization page, and from there to My Account,
 * at every sign-in. When an approved customer arrives on that page the flag is
 * cleared, so their next sign-in goes where they were heading. (It is done on
 * that page and not at NOTIFY_LOGIN_SUCCESS, where the address gate may
 * redirect before a second observer is told.)
 *
 * @package  Admin Add Customer
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('zcObserverAacPendingNotice', false)) {
class zcObserverAacPendingNotice extends base
{
    /** Mirrors core's Customer::AUTH_OK and Customer::AUTH_NO_PURCHASE. */
    protected const AUTH_OK = 0;
    protected const AUTH_NO_PURCHASE = 3;

    /** The value of the button's hidden "action" field. */
    public const RESEND_ACTION = 'aac_resend';

    public function __construct()
    {
        $this->staleActivationFlag();
        $this->pendingNotice();
    }

    /**
     * An approved customer on core's customers_authorization page was sent
     * there by a leftover activation_required flag: clear it.
     */
    protected function staleActivationFlag()
    {
        $page = defined('CUSTOMERS_AUTHORIZATION_FILENAME') ? CUSTOMERS_AUTHORIZATION_FILENAME : 'customers_authorization';
        if (($_GET['main_page'] ?? '') !== $page || !empty($_GET['reset_token'])) {
            return;
        }
        if (!isset($_SESSION['customers_authorization']) || (int)$_SESSION['customers_authorization'] !== self::AUTH_OK) {
            return;
        }
        $customer_id = $this->customerId();
        if ($customer_id === 0 || !$this->loadPlugin()) {
            return;
        }
        $activation = new addCustomersActivation();
        $activation->clearStaleActivationFlag($customer_id);
    }

    /**
     * For a signed-in pending account of this plugin's: answer the button's
     * POST, or add the notice to the page.
     */
    protected function pendingNotice()
    {
        // init_customer_auth (step 135) has just re-read this from the database.
        if ((int)($_SESSION['customers_authorization'] ?? self::AUTH_OK) !== self::AUTH_NO_PURCHASE) {
            return;
        }
        $customer_id = $this->customerId();
        if ($customer_id === 0 || !isset($GLOBALS['messageStack']) || !is_object($GLOBALS['messageStack'])) {
            return;
        }
        if (!$this->loadPlugin()) {
            return;
        }

        $activation = new addCustomersActivation();
        $account = $activation->getPendingAccount($customer_id);
        if ($account === false) {
            // Pending for some other reason (the store's own approval rules): not ours to explain.
            return;
        }

        if ($this->isResendRequest()) {
            $activation->sendNewLink($customer_id);
            // Whatever came of it, the notice on the next page says where things stand.
            zen_redirect(zen_href_link(FILENAME_ACCOUNT, '', 'SSL'));
        }

        // A message is printed as raw HTML, so the address is escaped where it is used.
        $charset = defined('CHARSET') ? CHARSET : 'utf-8';
        if ($activation->linkJustSent($account)) {
            $GLOBALS['messageStack']->add('header', sprintf(AAC_PENDING_NOTICE_SENT, htmlspecialchars($account['customers_email_address'], ENT_QUOTES, $charset)), 'success');
            return;
        }
        $GLOBALS['messageStack']->add('header', sprintf(AAC_PENDING_NOTICE, htmlspecialchars($account['customers_email_address'], ENT_QUOTES, $charset)) . ' ' . $this->resendButton(), 'caution');
    }

    /**
     * Is this request the button's POST? Core's init_sanitize (step 96) has
     * already turned away a POST whose securityToken is not the session's;
     * it is compared again here so this file does not lean on that.
     */
    protected function isResendRequest()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_POST['action'] ?? '') !== self::RESEND_ACTION) {
            return false;
        }
        if (($_GET['main_page'] ?? '') !== FILENAME_ADMIN_ADD_USER_ACTIVATE) {
            return false;
        }
        $session_token = (string)($_SESSION['securityToken'] ?? '');
        $posted_token = $_POST['securityToken'] ?? '';

        return ($session_token !== '' && is_string($posted_token) && hash_equals($session_token, $posted_token));
    }

    /**
     * The "E-Mail Me a New Link" button: a POST form, since asking for an
     * e-mail is not something a link (or a browser fetching links ahead of
     * time) should be able to do. zen_draw_form() adds the securityToken.
     *
     * The colors are set here so the button reads the same on any template:
     * white on #1a3b4d is 11.6:1, and the target is at least 44 by 44 pixels.
     * A store that wants its own look can restyle .aac-resend-button.
     */
    protected function resendButton()
    {
        return
            zen_draw_form('aac_resend', zen_href_link(FILENAME_ADMIN_ADD_USER_ACTIVATE, '', 'SSL'), 'post', 'class="aac-resend-form" style="display:inline-block;margin:0"') .
            zen_draw_hidden_field('action', self::RESEND_ACTION) .
            '<button type="submit" class="aac-resend-button" style="min-width:44px;min-height:44px;margin:4px 0;padding:8px 16px;font:inherit;font-weight:bold;line-height:1.5;color:#ffffff;background-color:#1a3b4d;border:2px solid #1a3b4d;border-radius:4px;cursor:pointer">' .
                AAC_PENDING_BUTTON .
            '</button>' .
            '</form>';
    }

    /**
     * The signed-in, non-guest customer's id, or 0.
     */
    protected function customerId()
    {
        if (empty($_SESSION['customer_id'])) {
            return 0;
        }
        if (function_exists('zen_in_guest_checkout') && zen_in_guest_checkout()) {
            return 0;
        }
        return (int)$_SESSION['customer_id'];
    }

    /**
     * Load what this observer needs from the plugin's own folder: the table and
     * page names, the activation class and the storefront text. Each is found
     * relative to this file, because core's storefront loaders are not
     * plugin-aware on every supported version (see the activation page's
     * header_php.php).
     *
     * @return bool false when something is missing, in which case nothing is shown
     */
    protected function loadPlugin()
    {
        $catalog_includes = dirname(__DIR__, 2);

        if (!defined('TABLE_ADMIN_ADD_USER_TOKENS') || !defined('FILENAME_ADMIN_ADD_USER_ACTIVATE')) {
            $names = dirname($catalog_includes, 2) . '/filenames.php';
            if (!is_file($names)) {
                return false;
            }
            require_once $names;
        }

        if (!class_exists('addCustomersActivation', false)) {
            $class = $catalog_includes . '/classes/addCustomersActivation.php';
            if (!is_file($class)) {
                return false;
            }
            require_once $class;
        }

        if (!defined('AAC_PENDING_NOTICE')) {
            $language = preg_replace('/[^a-z0-9_-]/i', '', (string)($_SESSION['language'] ?? 'english'));
            $text = $catalog_includes . '/languages/' . $language . '/extra_definitions/lang.aac_pending_notice.php';
            if (!is_file($text)) {
                $text = $catalog_includes . '/languages/english/extra_definitions/lang.aac_pending_notice.php';
            }
            if (!is_file($text)) {
                return false;
            }
            $define = require $text;
            foreach ((array)$define as $key => $value) {
                if (!defined($key)) {
                    define($key, $value);
                }
            }
        }

        return true;
    }
}
}
