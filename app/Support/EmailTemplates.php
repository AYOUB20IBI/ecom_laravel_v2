<?php

namespace App\Support;

use App\Models\EmailTemplate;
use App\Models\Order;
use App\Models\Setting;
use App\Notifications\TemplatedMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Every e-mail the site can send (b7al Shopify « Notifications »), each with its recipient,
 * an on/off switch and an editable template. A template is plain text with {{ variables }}:
 * no HTML is accepted and every line is escaped by the mail layout. A blank line starts a new
 * paragraph. The optional button points to a link chosen by the code.
 *
 * Recipients: « customer » = the customer of the order / account, « staff » = the list of
 * e-mails chosen for this alert in Paramètres › Notifications, « member » = the team member concerned.
 */
class EmailTemplates
{
    public const GROUPS = [
        'orders' => 'Commandes',
        'returns' => 'Retours et cartes cadeaux',
        'account' => 'Compte client',
        'staff' => 'Notifications de l\'équipe',
        'team' => 'Membres de l\'équipe',
    ];

    public const RECIPIENTS = [
        'customer' => 'Le client',
        'staff' => 'Les e-mails de l\'équipe choisis',
        'member' => 'Le membre de l\'équipe concerné',
    ];

    /**
     * key => definition. « to »: who receives it; « live »: false while the storefront part that
     * sends it (checkout, customer accounts) is not online yet; « always »: cannot be turned off.
     */
    public const DEFINITIONS = [
        // ── Commandes (client) ─────────────────────────────────────────────
        'order_confirmation' => [
            'group' => 'orders', 'to' => 'customer', 'to_detail' => 'E-mail saisi à la commande',
            'label' => 'Confirmation de commande', 'description' => 'Envoyé quand un client passe commande sur la boutique.',
            'variables' => ['prenom', 'nom', 'commande', 'total', 'articles', 'adresse'],
            'subject' => 'Commande {{ commande }} confirmée',
            'body' => "Merci pour votre commande {{ commande }} !\n\nArticles : {{ articles }}\nTotal : {{ total }} (paiement à la livraison)\n\nLivraison à : {{ adresse }}\n\nNous vous appellerons pour confirmer avant l'expédition.",
            'button' => null, 'default' => true, 'live' => false,
        ],
        'order_confirmed' => [
            'group' => 'orders', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Commande confirmée par téléphone', 'description' => 'Envoyé quand l\'équipe marque la commande « Confirmée » (paiement à la livraison).',
            'variables' => ['prenom', 'nom', 'commande', 'total', 'articles', 'adresse'],
            'subject' => 'Votre commande {{ commande }} est confirmée',
            'body' => "Merci d'avoir confirmé votre commande {{ commande }}.\n\nNous la préparons et l'expédions à : {{ adresse }}.\n\nMontant à payer à la livraison : {{ total }}.",
            'button' => null, 'default' => true, 'live' => true,
        ],
        'order_edited' => [
            'group' => 'orders', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Commande modifiée', 'description' => 'Envoyé quand l\'équipe modifie les articles ou l\'adresse d\'une commande.',
            'variables' => ['prenom', 'nom', 'commande', 'total', 'articles', 'adresse'],
            'subject' => 'Votre commande {{ commande }} a été modifiée',
            'body' => "Votre commande {{ commande }} a été mise à jour.\n\nArticles : {{ articles }}\nNouveau total : {{ total }}\n\nLivraison à : {{ adresse }}",
            'button' => null, 'default' => true, 'live' => true,
        ],
        'shipping_confirmation' => [
            'group' => 'orders', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Confirmation d\'expédition', 'description' => 'Envoyé quand la commande est traitée, avec le n° de suivi.',
            'variables' => ['prenom', 'nom', 'commande', 'total', 'suivi'],
            'subject' => 'Votre commande {{ commande }} est en route',
            'body' => "Bonne nouvelle : votre commande {{ commande }} a été expédiée.\n\nNuméro de suivi : {{ suivi }}\n\nMerci pour votre achat chez {{ boutique }}.",
            'button' => 'Suivre mon colis', 'default' => true, 'live' => true,
        ],
        'order_cancelled' => [
            'group' => 'orders', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Commande annulée', 'description' => 'Envoyé quand vous annulez une commande.',
            'variables' => ['prenom', 'nom', 'commande', 'total', 'motif'],
            'subject' => 'Votre commande {{ commande }} a été annulée',
            'body' => "Votre commande {{ commande }} a été annulée.\n\nPour toute question, contactez-nous : {{ email_boutique }}.",
            'button' => null, 'default' => true, 'live' => true,
        ],
        'refund' => [
            'group' => 'orders', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Remboursement', 'description' => 'Envoyé quand vous remboursez un client.',
            'variables' => ['prenom', 'nom', 'commande', 'montant'],
            'subject' => 'Remboursement de votre commande {{ commande }}',
            'body' => "Un remboursement de {{ montant }} a été effectué pour votre commande {{ commande }}.\n\nMerci pour votre confiance — {{ boutique }}.",
            'button' => null, 'default' => true, 'live' => true,
        ],

        // ── Retours et cartes cadeaux (client) ─────────────────────────────
        'return_created' => [
            'group' => 'returns', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Retour ou échange accepté', 'description' => 'Envoyé quand un retour ou un échange est créé pour une commande.',
            'variables' => ['prenom', 'nom', 'commande', 'retour', 'articles_retour'],
            'subject' => 'Votre demande de retour {{ retour }}',
            'body' => "Nous avons enregistré votre retour {{ retour }} pour la commande {{ commande }}.\n\nArticles à renvoyer : {{ articles_retour }}\n\nNous vous tiendrons informé(e) dès réception.",
            'button' => null, 'default' => true, 'live' => true,
        ],
        'return_received' => [
            'group' => 'returns', 'to' => 'customer', 'to_detail' => 'E-mail de la commande',
            'label' => 'Retour reçu', 'description' => 'Envoyé quand le retour est marqué comme reçu.',
            'variables' => ['prenom', 'nom', 'commande', 'retour', 'articles_retour'],
            'subject' => 'Nous avons bien reçu votre retour {{ retour }}',
            'body' => "Nous avons bien reçu les articles de votre retour {{ retour }} : {{ articles_retour }}.\n\nLe remboursement ou l'échange sera traité très prochainement.",
            'button' => null, 'default' => true, 'live' => true,
        ],
        'gift_card_issued' => [
            'group' => 'returns', 'to' => 'customer', 'to_detail' => 'Client choisi sur la carte cadeau',
            'label' => 'Carte cadeau', 'description' => 'Envoyé avec le code quand vous créez une carte cadeau pour un client (si coché).',
            'variables' => ['prenom', 'nom', 'code_carte', 'montant', 'expiration'],
            'subject' => 'Votre carte cadeau {{ boutique }}',
            'body' => "Vous avez reçu une carte cadeau de {{ montant }}.\n\nCode : {{ code_carte }}\n\nValable jusqu'au : {{ expiration }}",
            'button' => 'Visiter la boutique', 'default' => true, 'live' => true,
        ],

        // ── Compte client ──────────────────────────────────────────────────
        'welcome' => [
            'group' => 'account', 'to' => 'customer', 'to_detail' => 'E-mail du compte créé',
            'label' => 'Bienvenue', 'description' => 'Envoyé quand un client crée un compte.',
            'variables' => ['prenom', 'nom'],
            'subject' => 'Bienvenue chez {{ boutique }}',
            'body' => "Votre compte a bien été créé.\n\nVous pouvez suivre vos commandes et enregistrer vos adresses depuis votre espace client.",
            'button' => 'Visiter la boutique', 'default' => true, 'live' => false,
        ],
        'customer_email_verification' => [
            'group' => 'account', 'to' => 'customer', 'to_detail' => 'E-mail du compte',
            'label' => 'Vérification de l\'e-mail', 'description' => 'Envoyé pour confirmer l\'adresse e-mail d\'un nouveau compte client.',
            'variables' => ['prenom', 'nom'],
            'subject' => 'Confirmez votre adresse e-mail',
            'body' => 'Cliquez sur le bouton pour confirmer votre adresse e-mail.',
            'button' => 'Confirmer mon e-mail', 'default' => true, 'live' => false, 'always' => true,
        ],
        'customer_password_reset' => [
            'group' => 'account', 'to' => 'customer', 'to_detail' => 'E-mail du compte',
            'label' => 'Mot de passe oublié', 'description' => 'Envoyé quand un client demande à réinitialiser son mot de passe.',
            'variables' => ['prenom', 'nom'],
            'subject' => 'Réinitialisez votre mot de passe',
            'body' => "Vous avez demandé à changer votre mot de passe.\n\nCe lien expire dans 60 minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail.",
            'button' => 'Choisir un nouveau mot de passe', 'default' => true, 'live' => false, 'always' => true,
        ],

        // ── Notifications de l'équipe ──────────────────────────────────────
        'staff_new_order' => [
            'group' => 'staff', 'to' => 'staff',
            'label' => 'Nouvelle commande', 'description' => 'Chaque nouvelle commande, avec le client et le total.',
            'variables' => ['commande', 'client', 'total', 'articles', 'adresse'],
            'subject' => 'Nouvelle commande {{ commande }} · {{ total }}',
            'body' => "Nouvelle commande {{ commande }} de {{ client }}.\n\nArticles : {{ articles }}\nTotal : {{ total }}\nLivraison : {{ adresse }}",
            'button' => 'Voir la commande', 'default' => true, 'live' => true,
        ],
        'staff_order_declined' => [
            'group' => 'staff', 'to' => 'staff',
            'label' => 'Commande refusée par le client', 'description' => 'Quand une commande est marquée « Refusée » à la confirmation.',
            'variables' => ['commande', 'client', 'total'],
            'subject' => 'Commande {{ commande }} refusée par le client',
            'body' => '{{ client }} a refusé la commande {{ commande }} ({{ total }}). Elle a été annulée et les articles remis en stock.',
            'button' => 'Voir la commande', 'default' => false, 'live' => true,
        ],
        'staff_low_stock' => [
            'group' => 'staff', 'to' => 'staff',
            'label' => 'Stock faible', 'description' => 'Quand une variante passe sous le seuil de stock faible.',
            'variables' => ['produit', 'stock'],
            'subject' => 'Stock faible : {{ produit }}',
            'body' => '{{ produit }} : il reste {{ stock }} en stock.',
            'button' => 'Voir le stock', 'default' => false, 'live' => true,
        ],
        'staff_new_review' => [
            'group' => 'staff', 'to' => 'staff',
            'label' => 'Nouvel avis client', 'description' => 'Quand un client laisse un avis sur un produit.',
            'variables' => ['produit', 'client', 'note'],
            'subject' => 'Nouvel avis {{ note }} sur {{ produit }}',
            'body' => '{{ client }} a laissé un avis {{ note }} sur {{ produit }}.',
            'button' => 'Voir les avis', 'default' => false, 'live' => true,
        ],
        'staff_new_return' => [
            'group' => 'staff', 'to' => 'staff',
            'label' => 'Nouveau retour ou échange', 'description' => 'Quand un retour ou un échange est créé.',
            'variables' => ['commande', 'client', 'retour', 'articles_retour'],
            'subject' => 'Nouveau retour {{ retour }}',
            'body' => "Retour {{ retour }} pour la commande {{ commande }} ({{ client }}).\n\nArticles : {{ articles_retour }}",
            'button' => 'Voir la commande', 'default' => false, 'live' => true,
        ],

        'staff_feed_failed' => [
            'group' => 'staff', 'to' => 'staff',
            'label' => 'Échec d\'une tâche planifiée', 'description' => 'Quand une mise à jour automatique (SFTP, FTP, Google Drive) échoue.',
            'variables' => ['tache', 'erreur'],
            'subject' => 'Échec de la tâche planifiée « {{ tache }} »',
            'body' => "La tâche planifiée « {{ tache }} » n'a pas pu mettre à jour la boutique.\n\nErreur : {{ erreur }}",
            'button' => 'Voir la tâche', 'default' => true, 'live' => true,
        ],

        // ── Membres de l'équipe ────────────────────────────────────────────
        'team_invitation' => [
            'group' => 'team', 'to' => 'member', 'to_detail' => 'La personne invitée',
            'label' => 'Invitation de l\'équipe', 'description' => 'Envoyé quand vous invitez une personne dans Utilisateurs et autorisations.',
            'variables' => ['nom_membre'],
            'subject' => 'Invitation à rejoindre {{ boutique }}',
            'body' => "Vous avez été invité à gérer la boutique {{ boutique }}.\n\nCe lien expire dans 60 minutes. Demandez un nouveau lien si nécessaire.",
            'button' => 'Choisir mon mot de passe', 'default' => true, 'live' => true, 'always' => true,
        ],
    ];

    public const VARIABLES = [
        'prenom' => 'Prénom du client', 'nom' => 'Nom du client', 'client' => 'Nom complet du client',
        'commande' => 'N° de commande (#1001)', 'total' => 'Total de la commande', 'articles' => 'Liste des articles',
        'adresse' => 'Adresse de livraison', 'suivi' => 'Numéro de suivi', 'motif' => 'Motif d\'annulation',
        'montant' => 'Montant', 'retour' => 'N° du retour (#1001-R1)', 'articles_retour' => 'Articles retournés',
        'code_carte' => 'Code de la carte cadeau', 'expiration' => 'Date d\'expiration',
        'produit' => 'Produit (et variante)', 'stock' => 'Quantité en stock', 'note' => 'Note de l\'avis (★)',
        'nom_membre' => 'Nom du membre invité',
        'tache' => 'Nom de la tâche planifiée', 'erreur' => 'Message d\'erreur',
        'boutique' => 'Nom de la boutique', 'email_boutique' => 'E-mail de la boutique',
    ];

    /** Most recipients per team alert. */
    public const MAX_RECIPIENTS = 10;

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::DEFINITIONS);
    }

    public static function definition(string $key): array
    {
        return self::DEFINITIONS[$key] + ['to_detail' => null, 'always' => false];
    }

    /** « Envoyé à » shown next to each e-mail. */
    public static function recipientLabel(string $key): string
    {
        $d = self::definition($key);
        if ($d['to'] === 'staff') {
            $emails = self::staffRecipients($key);

            return $emails ? implode(', ', $emails) : 'Aucun destinataire (ajoutez des e-mails)';
        }

        return self::RECIPIENTS[$d['to']].($d['to_detail'] ? ' ('.$d['to_detail'].')' : '');
    }

    /** @return array{subject: string, body: string, button_label: ?string, customized: bool} */
    public static function get(string $key): array
    {
        $d = self::DEFINITIONS[$key];
        $custom = EmailTemplate::query()->where('key', $key)->first();

        return [
            'subject' => $custom->subject ?? $d['subject'],
            'body' => $custom->body ?? $d['body'],
            'button_label' => $custom ? $custom->button_label : $d['button'],
            'customized' => (bool) $custom,
        ];
    }

    /** Is this e-mail turned on (Paramètres › Notifications)? */
    public static function enabled(string $key): bool
    {
        $d = self::definition($key);
        if ($d['always']) {
            return true;
        }

        return (bool) (Setting::group('notifications')[$key] ?? $d['default']);
    }

    /**
     * E-mails receiving a team alert. Until a list is saved, the former single « E-mail de l'équipe ».
     *
     * @return list<string>
     */
    public static function staffRecipients(string $key): array
    {
        $settings = Setting::group('notifications');
        $list = $settings['recipients'][$key] ?? null;
        if ($list === null) {
            $list = ($settings['staff_email'] ?? '') !== '' ? [$settings['staff_email']] : [];
        }

        return array_values(array_unique(array_filter((array) $list, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    /** Queues a customer e-mail when it is on. */
    public static function sendToCustomer(string $key, ?string $email, array $vars, ?string $actionUrl = null): bool
    {
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! self::enabled($key)) {
            return false;
        }
        DB::afterCommit(fn () => Notification::route('mail', $email)->notify(new TemplatedMail($key, $vars, $actionUrl)));

        return true;
    }

    /** Queues a team alert to its list of e-mails (after the transaction), when it is on. */
    public static function sendToStaff(string $key, array $vars, ?string $actionUrl = null): void
    {
        if (! self::enabled($key) || ! ($emails = self::staffRecipients($key))) {
            return;
        }
        DB::afterCommit(function () use ($key, $emails, $vars, $actionUrl) {
            foreach ($emails as $email) {
                Notification::route('mail', $email)->notify(new TemplatedMail($key, $vars, $actionUrl));
            }
        });
    }

    /** Variables of an order (+ the store's). */
    public static function orderVariables(Order $order, array $extra = []): array
    {
        $order->loadMissing('items');
        $a = $order->shipping_address ?? [];

        return [
            'prenom' => (string) ($a['first_name'] ?? ''),
            'nom' => (string) ($a['last_name'] ?? ''),
            'client' => $order->customerName(),
            'commande' => $order->name(),
            'total' => Money::format($order->total),
            'articles' => $order->items->map(fn ($i) => $i->quantity.' × '.$i->title.($i->variant_title ? ' ('.$i->variant_title.')' : ''))->implode(', '),
            'adresse' => implode(', ', array_filter([$a['address1'] ?? null, $a['address2'] ?? null, trim(($a['zip'] ?? '').' '.($a['city'] ?? ''))])),
            'suivi' => (string) ($order->tracking_number ?: '—'),
            'motif' => (string) ($order->cancel_reason ?? ''),
            ...$extra,
        ];
    }

    /** Fills {{ variables }}; unknown ones are removed. */
    public static function fill(string $text, array $vars): string
    {
        $vars += ['boutique' => (string) (Setting::get('store.name') ?: config('app.name')), 'email_boutique' => (string) Setting::get('store.email')];

        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $text) ?? $text;
    }

    /** Builds the e-mail. $actionUrl is only used when the template has a button label. */
    public static function mail(string $key, array $vars, ?string $actionUrl = null, ?array $template = null): MailMessage
    {
        $template ??= self::get($key);
        $staff = (self::DEFINITIONS[$key]['to'] ?? null) === 'staff';
        $greeting = $staff ? 'Bonjour,' : (($key === 'team_invitation' ? trim('Bonjour '.($vars['nom_membre'] ?? '')) : trim('Bonjour '.($vars['prenom'] ?? ''))).',');
        $mail = (new MailMessage)
            ->subject(self::fill($template['subject'], $vars))
            ->greeting($greeting);

        $paragraphs = preg_split('/\R{2,}/', trim(self::fill($template['body'], $vars))) ?: [];
        $button = $template['button_label'] && $actionUrl && preg_match('#^https?://#i', $actionUrl);
        foreach ($paragraphs as $i => $paragraph) {
            $mail->line(trim($paragraph));
            if ($button && $i === 0) {
                $mail->action(self::fill($template['button_label'], $vars), $actionUrl);
            }
        }
        if ($button && $paragraphs === []) {
            $mail->action(self::fill($template['button_label'], $vars), $actionUrl);
        }

        return $mail->salutation(self::fill('{{ boutique }}', $vars));
    }

    /** Example values for the preview and the test e-mail. */
    public static function sample(): array
    {
        return [
            'prenom' => 'Salma', 'nom' => 'Idrissi', 'client' => 'Salma Idrissi', 'commande' => '#1024', 'total' => Money::format(64000),
            'articles' => '1 × Caftan brodé (M), 2 × Babouches', 'adresse' => '3 av. Hassan II, 10000 Rabat',
            'suivi' => 'MA123456789', 'motif' => 'Demande du client', 'montant' => Money::format(22000),
            'retour' => '#1024-R1', 'articles_retour' => '1 × Caftan brodé (M)', 'code_carte' => 'ABCD EFGH 2345 WXYZ',
            'expiration' => '31 décembre 2027', 'produit' => 'Caftan brodé – M', 'stock' => '2', 'note' => '★★★★★',
            'nom_membre' => 'Youssef', 'tache' => 'Stock fournisseur', 'erreur' => 'Fichier introuvable sur le serveur : vérifiez le chemin.',
        ];
    }
}
