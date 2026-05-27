# BCC plugin for phpList

A small phpList 3.x plugin that adds one or more BCC recipients to every campaign email — added as **SMTP envelope recipients only**, never written into the visible message headers.

## Why this exists

phpList 3 has no built-in setting for an always-BCC address. The community workaround has been the generic [Custom Header plugin](https://resources.phplist.com/plugin/customheader), configured with header name `Bcc` and an address as the value. That works in the sense that the BCC recipient receives a copy — but it leaks the address by including a literal `Bcc:` line in the message headers visible to **every** recipient.

A real BCC should appear on the SMTP envelope only (the `RCPT TO` command), never inside the message itself. This plugin does that properly by calling PHPMailer's `addBCC()` on the mail object directly.

## What it does

- Reads a comma-separated list of email addresses from the **BCC addresses** setting
- For every campaign email phpList prepares, adds each valid address as a PHPMailer BCC recipient
- Adds no headers to the message body
- Leave the setting blank to disable without uninstalling

## Installation

In phpList admin → **Manage Plugins** → install from this URL:

```
https://github.com/AndreClements/phplist-plugin-bcc/archive/main.zip
```

Then enable the plugin.

## Configuration

Go to **Configuration → Settings** and find the **BCC addresses** field under the *campaign* category.

Enter one or more email addresses, comma-separated:

```
servicesupport@canon.co.za, archive@example.org
```

Save. Every subsequent campaign send will BCC those addresses.

To turn it off without uninstalling, clear the field and save.

## How it works

phpList's plugin API exposes a `messageHeaders($mail)` hook that fires for every outgoing message and passes the PHPMailer instance as `$mail`. The Custom Header plugin uses this hook to return `array('Bcc' => 'address')`, which phpList writes into the message headers — leaking the BCC.

This plugin uses the same hook but mutates `$mail` directly:

```php
$mail->addBCC($addr);
return array();
```

`addBCC()` registers the address as an SMTP envelope recipient (added to the `RCPT TO` list during send) without including it in the message body's headers. Result: the BCC recipient gets a copy; no other recipient can see who else was BCC'd.

## Verifying the fix

After installing, send a campaign test to an inbox you control (e.g. Gmail) with a BCC address set. View the full headers of the received message. With the **Custom Header** plugin you would see a `Bcc:` line; with this plugin you should see none — confirming the BCC is envelope-only.

## Compatibility

- phpList 3.x (uses the standard `phplistPlugin` base class and `messageHeaders` hook)
- Relies on PHPMailer's `addBCC()` method, which has been part of PHPMailer since v5.x — phpList 3 has shipped PHPMailer-based sending since its initial 3.0 release

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).

## Author

Andre Clements — built while working on a Canon SA service-rate-increase mailer (May 2026) where the Custom Header plugin's BCC leak was discovered during pre-send testing.
