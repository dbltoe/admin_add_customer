<?php
/**
 * Admin Add Customer -- address gate for customers added from the admin.
 *
 * The plugin creates each account with a placeholder address-book row with a
 * blank street, because customers_default_address_id has to point at a real
 * row, and the customer enters their own address after activating. Since
 * v1.2.8 the placeholder carries the store's own country (it was 0 before),
 * so core has a row to read and no longer logs "Undefined array key" warnings
 * at every sign-in. A blank street is what marks a placeholder.
 *
 * This observer asks the customer for a real address:
 *
 *   NOTIFY_LOGIN_SUCCESS     A customer with no usable address is sent to add
 *                            one, with a message that says so.
 *   every later page         A customer who signed in with no usable address
 *                            and wandered off without adding one is brought
 *                            back to the Add Address page. Through v1.2.7 core
 *                            did this by itself, because the placeholder's
 *                            country did not exist; now that it does, the
 *                            plugin has to.
 *   NOTIFY_MODULE_ADDRESS_BOOK_ADDED_ADDRESS_BOOK_RECORD
 *                            Their first real address replaces the
 *                            placeholder and becomes the primary address, and
 *                            they go back to the page they were heading for
 *                            when they signed in, if there was one.
 *
 * A customer who already has a real address while the primary still points
 * at the placeholder is repaired at sign-in, with no redirect.
 *
 * An account that has not opened its activation link yet is gated the same
 * way since v1.2.8 (it used to be left to core's message); an account pending
 * under the store's own approval rules is still left to core.
 *
 * Social Contact Footer ships the same gate (same session key, same placeholder
 * shape), so a store running both behaves the same; whichever observer runs
 * first does the work and the other finds nothing left to do.
 *
 * @package  Admin Add Customer
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('zcObserverAacAddressGate', false)) {
class zcObserverAacAddressGate extends base
{
    /** Where to send the customer once they have added an address; shared with Social Contact Footer. */
    public const RETURN_KEY = 'dbltoe_address_gate_return';

    /** Set at sign-in while the customer has no usable address; cleared when they add one. */
    public const NEEDED_KEY = 'aac_address_gate_needed';

    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_LOGIN_SUCCESS',
            'NOTIFY_MODULE_ADDRESS_BOOK_ADDED_ADDRESS_BOOK_RECORD',
        ]);

        // Observers are created on every storefront page, one step before core's own header
        // checks, so this is where a customer who still owes an address is held.
        $this->holdForAddress();
    }

    /**
     * Bring a customer who signed in with no usable address, and has not added
     * one since, back to the Add Address page.
     *
     * The session flag is read first, so this costs one array lookup for every
     * visitor it does not concern. The address form itself, signing in and out,
     * and any POST (a form already on its way, the pending notice's button) are
     * left alone, as is anything that is not an ordinary page.
     */
    protected function holdForAddress()
    {
        if (empty($_SESSION[self::NEEDED_KEY])) {
            return;
        }
        if (empty($_SESSION['customer_id'])) {
            unset($_SESSION[self::NEEDED_KEY]);
            return;
        }

        $page = isset($_GET['main_page']) ? (string)$_GET['main_page'] : '';
        $open = [
            defined('FILENAME_ADDRESS_BOOK_PROCESS') ? FILENAME_ADDRESS_BOOK_PROCESS : 'address_book_process',
            defined('FILENAME_LOGOFF') ? FILENAME_LOGOFF : 'logoff',
            defined('FILENAME_LOGIN') ? FILENAME_LOGIN : 'login',
        ];
        $method = isset($_SERVER['REQUEST_METHOD']) ? (string)$_SERVER['REQUEST_METHOD'] : 'GET';
        if (in_array($page, $open, true) || $method === 'POST') {
            return;
        }
        // An ajax call or similar has no page to send anywhere.
        $script = isset($_SERVER['SCRIPT_NAME']) ? basename((string)$_SERVER['SCRIPT_NAME']) : '';
        if (!defined('FILENAME_ADDRESS_BOOK_PROCESS') || $script !== 'index.php') {
            return;
        }

        $customer_id = $this->customerId();
        if ($customer_id === 0) {
            return;
        }
        $state = $this->addressState($customer_id);
        if ($state['default_usable']) {
            unset($_SESSION[self::NEEDED_KEY]);
            return;
        }
        if (!empty($state['usable'])) {
            $this->makePrimary($customer_id, $state['usable'][0]);
            unset($_SESSION[self::NEEDED_KEY]);
            return;
        }

        $this->sendToAddAddress();
    }

    public function updateNotifyLoginSuccess($class, $eventID, $param1 = null)
    {
        if (!empty($_SESSION['customers_authorization'])) {
            // An account awaiting the store's own approval goes where core sends it. One of
            // this plugin's own accounts that has not opened its activation link yet (v1.2.8)
            // is gated like any other, so its first page is "add your address" - but it is not
            // sent on to the page it was heading for afterwards, since that may be one a
            // pending account can't use.
            if ($this->isOwnPendingAccount()) {
                $this->gate(null);
            }
            return;
        }

        $return = null;
        if (isset($_SESSION['navigation']) && !empty($_SESSION['navigation']->snapshot['page'])) {
            $return = (string)$_SESSION['navigation']->snapshot['page'];
        }
        $this->gate($return);
    }

    /**
     * Is the signed-in customer an account this plugin created that is still
     * waiting for its activation link to be opened? That is the pending
     * authorization the plugin sets (3, may browse but not buy) together with
     * a row in the plugin's own token table; the row goes when the link is used.
     */
    protected function isOwnPendingAccount()
    {
        global $db;

        $customer_id = $this->customerId();
        if ($customer_id === 0 || (int)$_SESSION['customers_authorization'] !== 3 || !defined('TABLE_ADMIN_ADD_USER_TOKENS')) {
            return false;
        }
        $result = $db->Execute(
            "SELECT token_id
               FROM " . TABLE_ADMIN_ADD_USER_TOKENS . "
              WHERE customers_id = " . $customer_id . "
              LIMIT 1"
        );
        return !$result->EOF;
    }

    public function updateNotifyModuleAddressBookAddedAddressBookRecord($class, $eventID, $param1 = null)
    {
        $customer_id = $this->customerId();
        $address_id = (int)($param1['address_id'] ?? 0);
        if ($customer_id === 0 || $address_id === 0) {
            return;
        }

        $state = $this->addressState($customer_id);
        if ($state['default_usable'] || !in_array($address_id, $state['usable'], true)) {
            return;
        }
        $this->makePrimary($customer_id, $address_id);
        unset($_SESSION[self::NEEDED_KEY]);

        if (!empty($_SESSION[self::RETURN_KEY])) {
            $page = (string)$_SESSION[self::RETURN_KEY];
            unset($_SESSION[self::RETURN_KEY]);
            zen_redirect(zen_href_link($page, '', 'SSL'));
        }
    }

    /**
     * Repair a primary that points at an unusable row, or send a customer with
     * no usable address at all to add one.
     *
     * @param string|null $return page to go on to after the address is added
     */
    protected function gate($return)
    {
        $customer_id = $this->customerId();
        if ($customer_id === 0) {
            return;
        }

        $state = $this->addressState($customer_id);
        if ($state['default_usable']) {
            unset($_SESSION[self::NEEDED_KEY]);
            return;
        }
        if (!empty($state['usable'])) {
            $this->makePrimary($customer_id, $state['usable'][0]);
            unset($_SESSION[self::NEEDED_KEY]);
            return;
        }

        $_SESSION[self::NEEDED_KEY] = true;
        if ($return !== null && $return !== '') {
            $_SESSION[self::RETURN_KEY] = $return;
        } else {
            unset($_SESSION[self::RETURN_KEY]);
        }
        $this->sendToAddAddress();
    }

    /**
     * To the Add Address page, with the message that says why.
     */
    protected function sendToAddAddress()
    {
        $GLOBALS['messageStack']->add_session(
            'addressbook',
            defined('AAC_ADDRESS_GATE_NEEDED') ? AAC_ADDRESS_GATE_NEEDED : 'Your account has no address on file. Please add your address to continue.',
            'caution'
        );
        zen_redirect(zen_href_link(FILENAME_ADDRESS_BOOK_PROCESS, '', 'SSL'));
    }

    /**
     * The logged-in, non-guest customer's id, or 0.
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
     * The customer's usable address ids (those with a street, in a country
     * that exists) and whether the stored primary is one of them. Read past the
     * storefront query cache, since this request may just have written them.
     *
     * @return array{usable: int[], default_usable: bool}
     */
    protected function addressState($customer_id)
    {
        global $db;

        $usable = [];
        $result = $db->Execute(
            "SELECT ab.address_book_id
               FROM " . TABLE_ADDRESS_BOOK . " ab
                    INNER JOIN " . TABLE_COUNTRIES . " c ON c.countries_id = ab.entry_country_id
              WHERE ab.customers_id = " . (int)$customer_id . "
                AND ab.entry_street_address <> ''
              ORDER BY ab.address_book_id",
            null, false, 0, true
        );
        while (!$result->EOF) {
            $usable[] = (int)$result->fields['address_book_id'];
            $result->MoveNext();
        }

        $result = $db->Execute(
            "SELECT customers_default_address_id
               FROM " . TABLE_CUSTOMERS . "
              WHERE customers_id = " . (int)$customer_id,
            1, false, 0, true
        );
        $default_id = $result->EOF ? 0 : (int)$result->fields['customers_default_address_id'];

        return ['usable' => $usable, 'default_usable' => in_array($default_id, $usable, true)];
    }

    /**
     * Make $address_id the customer's primary address, in the database and in
     * the session values login() set, and remove the placeholder row(s).
     */
    protected function makePrimary($customer_id, $address_id)
    {
        global $db;

        $result = $db->Execute(
            "SELECT entry_country_id, entry_zone_id
               FROM " . TABLE_ADDRESS_BOOK . "
              WHERE address_book_id = " . (int)$address_id . "
                AND customers_id = " . (int)$customer_id,
            1, false, 0, true
        );
        if ($result->EOF) {
            return;
        }

        $db->Execute(
            "UPDATE " . TABLE_CUSTOMERS . "
                SET customers_default_address_id = " . (int)$address_id . "
              WHERE customers_id = " . (int)$customer_id
        );

        // The placeholder this plugin (or Social Contact Footer) wrote: no street.
        $placeholders = [];
        $rows = $db->Execute(
            "SELECT address_book_id
               FROM " . TABLE_ADDRESS_BOOK . "
              WHERE customers_id = " . (int)$customer_id . "
                AND entry_street_address = ''",
            null, false, 0, true
        );
        while (!$rows->EOF) {
            $placeholders[] = (int)$rows->fields['address_book_id'];
            $rows->MoveNext();
        }
        if (!empty($placeholders)) {
            $db->Execute(
                "DELETE FROM " . TABLE_ADDRESS_BOOK . "
                  WHERE customers_id = " . (int)$customer_id . "
                    AND address_book_id IN (" . implode(',', $placeholders) . ")"
            );
        }

        $old_default = (int)($_SESSION['customer_default_address_id'] ?? 0);
        $_SESSION['customer_default_address_id'] = (int)$address_id;
        $_SESSION['customer_country_id'] = (int)$result->fields['entry_country_id'];
        $_SESSION['customer_zone_id'] = (int)$result->fields['entry_zone_id'];
        foreach (['sendto', 'billto'] as $key) {
            if (isset($_SESSION[$key]) && ((int)$_SESSION[$key] === $old_default || in_array((int)$_SESSION[$key], $placeholders, true))) {
                $_SESSION[$key] = (int)$address_id;
            }
        }
    }
}
}
