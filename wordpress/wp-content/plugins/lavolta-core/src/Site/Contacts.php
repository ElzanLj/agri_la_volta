<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\App;
use LaVolta\Config;
use LaVolta\Support\WhatsApp;

/**
 * Public contact details. They come from the site settings (Admin > Impostazioni) and, for every detail
 * the owner has left empty there, from the environment (PUBLIC_PHONE, PUBLIC_EMAIL, PUBLIC_ADDRESS,
 * WHATSAPP_NUMBER). They are shown only when filled in: no value is ever invented.
 */
final class Contacts
{
    public function __construct(
        /** Landline (or the PUBLIC_PHONE of the environment). */
        public readonly string $phone,
        public readonly string $email,
        public readonly string $address,
        public readonly ?string $whatsappDigits,
        public readonly string $mobile = '',
        /** When the phones are answered, in the language of the page; "" when not filled in. */
        public readonly string $phoneHours = '',
        /** Google Maps link typed by the owner; "" = build one from the address. */
        public readonly string $mapsUrl = '',
    ) {
    }

    /** The environment only (no settings): kept for the places that have no database, and for the tests. */
    public static function fromConfig(Config $config): self
    {
        return self::fromSettings(SiteSettings::empty(), $config, 'it');
    }

    /** Settings first; an empty setting falls back to the environment (a setting left empty never erases the environment value). */
    public static function fromSettings(SiteSettings $settings, Config $config, string $locale): self
    {
        $email = $settings->get('email');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = trim($config->string('PUBLIC_EMAIL'));
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) === false ? '' : $email;
        }
        $defaultCountry = $config->string('WHATSAPP_DEFAULT_COUNTRY_CODE', '39');
        $whatsapp = WhatsApp::normalize($settings->get('whatsapp'), $defaultCountry)
            ?? WhatsApp::normalize($config->string('WHATSAPP_NUMBER'), $defaultCountry);

        $landline = $settings->get('phone_landline');
        $mobile = $settings->get('phone_mobile');
        if ($landline === '' && $mobile === '') {
            $landline = trim($config->string('PUBLIC_PHONE')); // the environment has one number: it is shown as "Telefono"
        }
        $address = $settings->get('address');

        return new self(
            $landline,
            $email,
            $address !== '' ? $address : trim($config->string('PUBLIC_ADDRESS')),
            $whatsapp,
            $mobile,
            $settings->phoneHours($locale),
            $settings->get('maps_url'),
        );
    }

    public static function current(): self
    {
        $app = App::current();
        return self::fromSettings(SiteSettings::current(), $app->config, Locale::current());
    }

    public function isEmpty(): bool
    {
        return $this->phone === '' && $this->mobile === '' && $this->email === '' && $this->address === '' && $this->whatsappDigits === null;
    }

    public function hasPhone(): bool
    {
        return $this->phone !== '' || $this->mobile !== '';
    }

    /** The number used where a single one is needed (structured data): the landline, else the mobile. */
    public function primaryPhone(): string
    {
        return $this->phone !== '' ? $this->phone : $this->mobile;
    }

    /** "tel:" link target, or null when the number has no digits. */
    public function phoneHref(): ?string
    {
        return self::telHref($this->phone);
    }

    public function mobileHref(): ?string
    {
        return self::telHref($this->mobile);
    }

    public static function telHref(string $number): ?string
    {
        $clean = preg_replace('/[^0-9+]/', '', $number) ?? '';
        return preg_match('/^\+?[0-9]{6,15}\z/', $clean) ? 'tel:' . $clean : null;
    }

    /**
     * Link to the position on Google Maps (a plain link, no embedded map, no API): the address typed by the owner
     * wins; otherwise one is built from the address; null without either.
     */
    public function mapsLink(): ?string
    {
        if ($this->mapsUrl !== '') {
            return $this->mapsUrl;
        }
        $oneLine = trim((string) preg_replace('/\s*[\r\n]+\s*/', ', ', $this->address));
        return $oneLine === '' ? null : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($oneLine);
    }

    /** wa.me link with a pre-filled, editable message; null when no WhatsApp number is configured. */
    public function whatsappLink(string $message): ?string
    {
        return $this->whatsappDigits === null ? null : WhatsApp::link($this->whatsappDigits, $message);
    }

    /**
     * Closing lines of the e-mails to guests: the name, the phones and the e-mail address. Only what is filled in.
     */
    public function signature(string $name): string
    {
        $lines = [$name];
        if ($this->phone !== '') {
            $lines[] = $this->phone;
        }
        if ($this->mobile !== '') {
            $lines[] = $this->mobile;
        }
        if ($this->email !== '') {
            $lines[] = $this->email;
        }
        return implode("\n", array_map(static fn (string $line): string => \LaVolta\Mail\MailMessage::oneLine($line), $lines)) . "\n";
    }
}
