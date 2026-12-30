<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\Page;
use LaVolta\Wp\Admin\Simplify;
use LaVolta\Wp\Admin\View;

/**
 * Sistema › WordPress: the screens of WordPress that left the menu (Simplify), each with what it is for, the
 * switch of the full menu (a preference of this user, no history) and the language of the panel.
 */
final class WordPressPage extends Page
{
    private const ACTION = 'wp_full';

    public function slug(): string
    {
        return AdminUrl::slug('wordpress');
    }

    public function title(): string
    {
        return __('WordPress', 'lavolta');
    }

    protected function handlePost(): void
    {
        $userId = get_current_user_id();
        $this->verifyPost(self::ACTION, $userId);

        $full = Input::post('wp_full') === '1';
        if ($full) {
            update_user_meta($userId, Simplify::FULL_META, '1');
            Flash::ok(__('Fatto: ora a sinistra c\'è il menu completo di WordPress. Per tornare a quello semplice, usa il pulsante qui sotto.', 'lavolta'));
        } else {
            delete_user_meta($userId, Simplify::FULL_META);
            Flash::ok(__('Fatto: il menu è tornato quello semplice.', 'lavolta'));
        }
        $this->redirect(AdminUrl::page('wordpress'));
    }

    public function render(): void
    {
        $userId = get_current_user_id();
        View::render('wordpress/index', $this->title(), [
            'userId' => $userId,
            'fullMenu' => Simplify::fullMenu($userId),
            'screens' => $this->screens(),
            'italianInstalled' => in_array('it_IT', get_available_languages(), true),
            'panelItalian' => get_user_locale($userId) === 'it_IT',
            'profileUrl' => admin_url('profile.php'),
        ]);
    }

    /**
     * The screens of WordPress the owner rarely needs: what each is for, in plain words.
     *
     * @return list<array{title: string, url: string, text: string}>
     */
    private function screens(): array
    {
        $screens = [
            ['update_core', __('Aggiornamenti', 'lavolta'), 'update-core.php', __('Nuove versioni di WordPress, dei plugin e dei temi. Prima di aggiornare serve una copia di sicurezza del sito.', 'lavolta')],
            ['activate_plugins', __('Plugin', 'lavolta'), 'plugins.php', __('I programmi aggiunti a WordPress, compreso quello dell\'agriturismo («La Volta»). Disattivarne uno può fermare le prenotazioni.', 'lavolta')],
            ['switch_themes', __('Temi', 'lavolta'), 'themes.php', __('L\'aspetto grafico del sito. Il sito usa il tema «La Volta»: cambiarlo cambia tutte le pagine.', 'lavolta')],
            ['list_users', __('Utenti', 'lavolta'), 'users.php', __('Gli account che entrano nel pannello. Il sito ne prevede uno solo; il tuo nome e la tua email si cambiano da Profilo.', 'lavolta')],
            ['manage_options', __('Impostazioni generali', 'lavolta'), 'options-general.php', __('Nome del sito, indirizzo, fuso orario e lingua del sito. Un indirizzo sbagliato rende il sito irraggiungibile.', 'lavolta')],
            ['view_site_health_checks', __('Salute del sito', 'lavolta'), 'site-health.php', __('Il controllo di WordPress su server, sicurezza e configurazione, con i controlli dell\'agriturismo.', 'lavolta')],
        ];
        $list = [];
        foreach ($screens as [$capability, $title, $path, $text]) {
            if (current_user_can($capability)) {
                $list[] = ['title' => $title, 'url' => admin_url($path), 'text' => $text];
            }
        }
        return $list;
    }
}
