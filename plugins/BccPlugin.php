<?php
/**
 * BCC plugin for phpList 3.x
 *
 * Adds BCC recipients to campaign emails on a per-campaign basis, with an
 * optional global fallback. BCCs are added as SMTP envelope recipients via
 * PHPMailer's addBCC() — never written into message headers visible to other
 * recipients (unlike the generic Custom Header plugin's `Bcc` workaround,
 * which leaks the address into every recipient's copy).
 *
 * Per-campaign configuration lives in the campaign editor's "BCC" tab; the
 * global setting under Configuration → Settings acts as a fallback default
 * for campaigns that leave the per-campaign field blank. A checkbox in the
 * per-campaign tab lets a specific campaign opt out of the global default.
 *
 * Non-campaign mails (subscribe confirmations, password resets, system
 * notifications) never receive a BCC — the plugin detects them by an absent
 * or non-positive `messageid` on the PHPMailer instance.
 *
 * @author    Andre Clements <andre@onethread.co.za>
 * @license   GPL-3.0-or-later
 * @link      https://github.com/AndreClements/phplist-plugin-bcc
 */

class BccPlugin extends phplistPlugin
{
    public $name = 'BCC';
    public $version = '0.2.0';
    public $enabled = true;
    public $authors = 'Andre Clements';
    public $description = 'A BCC plugin for phpList that does not leak. Adds BCC recipients to campaign emails, never visible in the headers other recipients receive. Per-campaign tab in the campaign editor with an optional global fallback. Useful for compliance archives and tracking copies.';
    public $documentationUrl = 'https://github.com/AndreClements/phplist-plugin-bcc#readme';
    public $coderoot = '';

    public $settings = array(
        'bcc_addresses' => array(
            'value'       => '',
            'description' => 'Default BCC addresses (comma-separated). Applied only to campaigns whose own BCC tab is left blank. Campaigns can override or opt out via the BCC tab in the campaign editor. Never written into the headers other recipients receive. Leave blank to require explicit per-campaign configuration.',
            'type'        => 'text',
            'allowempty'  => 1,
            'category'    => 'campaign',
        ),
    );

    /**
     * Render the per-campaign BCC tab on the campaign edit screen.
     *
     * Two fields are POSTed back and round-tripped via phpList's messagedata
     * key-value store (storemessage.php auto-persists every $_POST key):
     *   - bcc_addresses_campaign: textarea of comma-separated addresses
     *   - bcc_inherit_toggle:     checkbox; when checked, this campaign sends
     *                              with no BCC regardless of the global default
     *
     * A hidden input precedes the checkbox so an unchecked state POSTs as
     * empty string rather than being absent (HTML checkbox semantics).
     */
    public function sendMessageTab($messageid = 0, $messagedata = array())
    {
        $perCampaign = isset($messagedata['bcc_addresses_campaign'])
            ? (string) $messagedata['bcc_addresses_campaign']
            : '';
        $ignoreGlobal = !empty($messagedata['bcc_inherit_toggle']);
        $globalDefault = trim((string) getConfig('bcc_addresses'));

        if ($ignoreGlobal) {
            $hint = '<em>This campaign is set to send with no BCC at all (ignoring the global default).</em>';
        } elseif ($perCampaign === '' && $globalDefault !== '') {
            $hint = sprintf(
                '<em>Inheriting global default: <code>%s</code>. Type addresses here to override.</em>',
                htmlspecialchars($globalDefault, ENT_QUOTES, 'UTF-8')
            );
        } elseif ($perCampaign === '') {
            $hint = '<em>Leave blank for no BCC on this campaign. (No global default is set.)</em>';
        } else {
            $hint = '<em>This campaign overrides the global default with the addresses above.</em>';
        }

        $textareaStyle = $ignoreGlobal ? ' style="opacity:0.4;"' : '';

        return sprintf(
            '<table>
                <tr>
                    <td><strong>BCC addresses for this campaign</strong><br/>
                        <p class="small">Comma-separated. Never visible in the headers other recipients receive.</p>
                    </td>
                    <td>
                        <textarea name="bcc_addresses_campaign" rows="3" cols="40"%s>%s</textarea><br/>
                        <p class="small">%s</p>
                    </td>
                </tr>
                <tr>
                    <td><strong>Ignore global default</strong><br/>
                        <p class="small">Send this campaign with no BCC at all, even if a global default is configured.</p>
                    </td>
                    <td>
                        <input type="hidden" name="bcc_inherit_toggle" value="" />
                        <input type="checkbox" name="bcc_inherit_toggle" value="1"%s />
                    </td>
                </tr>
            </table>',
            $textareaStyle,
            htmlspecialchars($perCampaign, ENT_QUOTES, 'UTF-8'),
            $hint,
            $ignoreGlobal ? ' checked="checked"' : ''
        );
    }

    public function sendMessageTabTitle($messageid = 0)
    {
        return 'BCC';
    }

    public function sendMessageTabInsertBefore()
    {
        return 'Finish';
    }

    /**
     * Called for every outgoing message. Resolves the effective BCC list and
     * mutates the PHPMailer instance directly via addBCC(), returning an empty
     * array so phpList does not write anything into the visible headers.
     *
     * Precedence:
     *   1. Non-campaign mails (no positive messageid): skip entirely.
     *   2. Campaign with bcc_inherit_toggle set: no BCC.
     *   3. Campaign with non-empty bcc_addresses_campaign: use it.
     *   4. Otherwise: fall back to global bcc_addresses setting.
     *
     * @param PHPMailer $mail
     * @return array always empty — nothing is added to message headers
     */
    public function messageHeaders($mail)
    {
        $msgid = isset($mail->messageid) ? $mail->messageid : null;
        if (!is_numeric($msgid) || (int) $msgid <= 0) {
            return array();
        }
        $msgid = (int) $msgid;

        $messagedata = loadMessageData($msgid);

        if (!empty($messagedata['bcc_inherit_toggle'])) {
            return array();
        }

        $perCampaign = isset($messagedata['bcc_addresses_campaign'])
            ? trim((string) $messagedata['bcc_addresses_campaign'])
            : '';

        if ($perCampaign !== '') {
            $addresses = $this->parseAddresses($perCampaign);
            if (empty($addresses)) {
                logEvent(sprintf(
                    'BCC plugin: no valid addresses parsed from per-campaign list for message %d — sending with no BCC (not falling back to global)',
                    $msgid
                ));
                return array();
            }
        } else {
            $addresses = $this->parseAddresses(trim((string) getConfig('bcc_addresses')));
        }

        foreach ($addresses as $addr) {
            $mail->addBCC($addr);
        }

        return array();
    }

    /**
     * Tokenise a raw user-typed string into validated email addresses.
     * Splits on whitespace, commas, and semicolons; drops anything that
     * fails FILTER_VALIDATE_EMAIL.
     *
     * @param string $raw
     * @return array list of valid email addresses (may be empty)
     */
    private function parseAddresses($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return array();
        }

        $valid = array();
        foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $token = trim($token);
            if ($token !== '' && filter_var($token, FILTER_VALIDATE_EMAIL)) {
                $valid[] = $token;
            }
        }
        return $valid;
    }
}
