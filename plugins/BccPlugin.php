<?php
/**
 * BCC plugin for phpList 3.x
 *
 * Adds one or more BCC recipients to every campaign email. BCCs are added as
 * SMTP envelope recipients via PHPMailer's addBCC() method and are NOT included
 * in the message headers visible to other recipients.
 *
 * This is the difference vs the generic "Custom Header" plugin: that plugin
 * returns Bcc as a literal message header from messageHeaders(), which leaks
 * the BCC address into the visible headers of every recipient's copy. This
 * plugin uses the same hook but mutates the PHPMailer instance directly so the
 * BCC is envelope-only, as a real BCC should be.
 *
 * @author    Andre Clements <andre@onethread.co.za>
 * @license   GPL-3.0-or-later
 * @link      https://github.com/AndreClements/phplist-plugin-bcc
 */

class BccPlugin extends phplistPlugin
{
    public $name = 'BCC';
    public $version = '0.1.0';
    public $enabled = true;
    public $authors = 'Andre Clements';
    public $description = 'Adds one or more BCC recipients (envelope-only, not visible in message headers) to every campaign email. Useful for compliance archives and tracking copies.';
    public $coderoot = '';

    public $settings = array(
        'bcc_addresses' => array(
            'value'       => '',
            'description' => 'BCC addresses, comma-separated. Added as SMTP envelope recipients on every campaign send; never written into the message headers visible to other recipients. Leave blank to disable.',
            'type'        => 'text',
            'allowempty'  => 1,
            'category'    => 'campaign',
        ),
    );

    /**
     * Called by phpList for every message being prepared for send. The $mail
     * argument is the PHPMailer instance, so we can call addBCC() on it
     * directly and return an empty headers array — the BCC goes onto the
     * SMTP envelope but never into the message body.
     *
     * @param PHPMailer $mail
     * @return array empty (we add nothing to the message headers)
     */
    public function messageHeaders($mail)
    {
        $raw = trim((string) getConfig('bcc_addresses'));
        if ($raw === '') {
            return array();
        }

        foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $addr) {
            if (filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                $mail->addBCC($addr);
            }
        }

        return array();
    }
}
