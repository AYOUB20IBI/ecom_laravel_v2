<?php

namespace App\Support;

/**
 * « Pied de page complet » (Modèles › Créer): engagements, newsletter, trois cartes avec bouton,
 * liens en accordéon, contact / paiement / réseaux, texte de référencement et copyright.
 * Sizes follow a classic fashion-store footer: Raleway titles (18 / 20 / 28 / 32 px), Open Sans 14 px text,
 * 12 px SEO text. Icons and payment marks are <img> (SVG in /images/icons): replace them from the
 * builder's media picker. Responsive: 4 → 2 columns, cards and bottom row stacked on tablet and mobile.
 */
class FooterStarter
{
    private const I = '/images/icons/';

    public const HTML = '<div class="ce-ft">'
        // Engagements
        .'<div class="ce-ft__perks">'
        .'<div class="ce-ft__perk"><img class="ce-ft__perk-icon" src="'.self::I.'chat.svg" alt=""><p class="ce-ft__perk-title">Le service client</p><p class="ce-ft__perk-text">À votre écoute</p></div>'
        .'<div class="ce-ft__perk"><img class="ce-ft__perk-icon" src="'.self::I.'truck.svg" alt=""><p class="ce-ft__perk-title">La livraison</p><p class="ce-ft__perk-text">Partout au Maroc</p></div>'
        .'<div class="ce-ft__perk"><img class="ce-ft__perk-icon" src="'.self::I.'return.svg" alt=""><p class="ce-ft__perk-title">Les retours</p><p class="ce-ft__perk-text">Simples et rapides</p></div>'
        .'<div class="ce-ft__perk"><img class="ce-ft__perk-icon" src="'.self::I.'lock.svg" alt=""><p class="ce-ft__perk-title">Le paiement</p><p class="ce-ft__perk-text">À la livraison ou par carte</p></div>'
        .'</div>'
        // Newsletter
        .'<div class="ce-ft__news"><div data-ce-widget="newsletter" data-ce-heading="La newsletter" data-ce-text="Restez informé(e) de nos nouveautés : ventes privées, offres exclusives, nouvelles collections et actualités."></div>'
        .'<p class="ce-ft__privacy">Pour plus d\'informations sur vos données personnelles, <a href="/pages/confidentialite">cliquez-ici</a>.</p></div>'
        // Cartes
        .'<div class="ce-ft__cards">'
        .'<div class="ce-ft__card"><img class="ce-ft__card-icon" src="'.self::I.'star-accent.svg" alt=""><p class="ce-ft__card-title">Le club fidélité</p><p class="ce-ft__card-text">De jolis privilèges en exclusivité</p><a class="ce-ft__btn" href="/pages/club-fidelite">Adhérer</a></div>'
        .'<div class="ce-ft__card"><img class="ce-ft__card-icon" src="'.self::I.'gift-accent.svg" alt=""><p class="ce-ft__card-title">La carte cadeau</p><p class="ce-ft__card-text">Valable en boutique et en ligne</p><a class="ce-ft__btn" href="/pages/carte-cadeau">Découvrir</a></div>'
        .'<div class="ce-ft__card"><img class="ce-ft__card-icon" src="'.self::I.'pin-accent.svg" alt=""><p class="ce-ft__card-title">Nos boutiques</p><p class="ce-ft__card-text">Trouvez une boutique près de chez vous</p><a class="ce-ft__btn" href="/pages/nos-boutiques">Rechercher</a></div>'
        .'</div>'
        // Liens (accordéon)
        .'<div class="ce-ft__links">'
        .'<details class="ce-ft__acc"><summary class="ce-ft__acc-title">Aide et services</summary><div class="ce-ft__acc-body"><div data-ce-widget="menu" data-ce-handle="footer" data-ce-layout="vertical"></div></div></details>'
        .'<details class="ce-ft__acc"><summary class="ce-ft__acc-title">La maison</summary><div class="ce-ft__acc-body"><a href="/pages/notre-histoire">Notre histoire</a><a href="/pages/nos-engagements">Nos engagements</a><a href="/pages/nous-contacter">Nous contacter</a></div></details>'
        .'<details class="ce-ft__acc"><summary class="ce-ft__acc-title">Infos légales et cookies</summary><div class="ce-ft__acc-body"><a href="/pages/mentions-legales">Mentions légales</a><a href="/pages/cgv">Conditions générales de vente</a><a href="/pages/confidentialite">Politique de confidentialité</a></div></details>'
        .'</div>'
        // Contact · paiement · réseaux
        .'<div class="ce-ft__bottom">'
        .'<div class="ce-ft__col"><p class="ce-ft__bottom-title">Une question ?</p><div class="ce-ft__contact"><div data-ce-widget="store" data-ce-field="phone"></div><div data-ce-widget="store" data-ce-field="email"></div></div></div>'
        .'<div class="ce-ft__col"><p class="ce-ft__bottom-title">Paiement 100% sécurisé</p><div class="ce-ft__pay">'
        .'<img src="'.self::I.'pay-cod.svg" alt="Paiement à la livraison" title="Paiement à la livraison">'
        .'<img src="'.self::I.'pay-visa.svg" alt="Visa" title="Visa">'
        .'<img src="'.self::I.'pay-mastercard.svg" alt="Mastercard" title="Mastercard">'
        .'<img src="'.self::I.'pay-card.svg" alt="Carte bancaire" title="Carte bancaire">'
        .'<img src="'.self::I.'pay-paypal.svg" alt="PayPal" title="PayPal">'
        .'</div></div>'
        .'<div class="ce-ft__col"><p class="ce-ft__bottom-title">Suivez-nous</p><div class="ce-ft__social">'
        .'<a href="https://www.facebook.com/" target="_blank" title="Facebook"><img src="'.self::I.'facebook.svg" alt="Facebook"></a>'
        .'<a href="https://www.tiktok.com/" target="_blank" title="TikTok"><img src="'.self::I.'tiktok.svg" alt="TikTok"></a>'
        .'<a href="https://www.instagram.com/" target="_blank" title="Instagram"><img src="'.self::I.'instagram.svg" alt="Instagram"></a>'
        .'<a href="https://www.youtube.com/" target="_blank" title="YouTube"><img src="'.self::I.'youtube.svg" alt="YouTube"></a>'
        .'</div></div>'
        .'</div>'
        // Texte de référencement
        .'<div class="ce-ft__seo"><p>Notre boutique en ligne vous propose une large sélection de produits choisis avec soin, à la fois élégants et durables. Découvrez nos <a href="/collections/all">nouveautés</a>, nos collections de saison et nos idées cadeaux pour toutes les occasions. Profitez de la livraison partout au Maroc, du paiement à la livraison et d\'un service client à votre écoute. Remplacez ce texte par une présentation de votre boutique et des liens vers vos collections : il aide Google à mieux comprendre votre site.</p></div>'
        .'<div class="ce-ft__copy"><div data-ce-widget="copyright"></div></div>'
        .'</div>';

    // Palette and fonts (change them here or in the builder): accent, text, soft background.
    public const CSS = '.ce-ft{--ft-accent:#576ea5;--ft-ink:#011e41;--ft-soft:#f1f5ff;--ft-title:"Raleway",Arial,Helvetica,sans-serif;--ft-text:"Open Sans",Arial,Helvetica,sans-serif;color:var(--ft-ink);font-family:var(--ft-text);font-size:14px;line-height:1.4}'
        .'.ce-ft a{color:inherit}.ce-ft img{display:inline-block;max-width:100%}'
        .'.ce-ft__perk-title,.ce-ft__card-title,.ce-ft__bottom-title,.ce-ft .ce-news__title{font-family:var(--ft-title);font-weight:400;color:var(--ft-ink)}'
        // Engagements
        .'.ce-ft__perks{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:24px;max-width:1440px;margin:0 auto;padding:48px 24px;text-align:center;border-top:1px solid rgba(1,30,65,.08)}'
        .'.ce-ft__perk-icon{width:24px;height:24px;margin:0 auto 8px}'
        .'.ce-ft__perk-title{margin:0;font-size:18px;line-height:1.2}.ce-ft__perk-text{margin:2px 0 0}'
        // Newsletter (restyles the newsletter widget)
        .'.ce-ft__news{padding:56px 24px 32px;text-align:center;background-color:var(--ft-soft)}'
        .'.ce-ft__news .ce-news{max-width:900px;padding:0;border-radius:0;background:none}'
        .'.ce-ft__news .ce-news__title{font-size:32px;line-height:1.2;letter-spacing:0}'
        .'.ce-ft__news .ce-news__text{max-width:none;margin-top:20px;font-size:14px;color:var(--ft-ink)}'
        .'.ce-ft__news .ce-news__form{max-width:560px;margin-top:28px;gap:20px;align-items:flex-end}'
        .'.ce-ft__news .ce-news__input{height:40px;padding:0 2px;border:0;border-bottom:1px solid var(--ft-ink);border-radius:0;background:transparent;font-size:14px;font-style:italic;color:var(--ft-ink)}'
        .'.ce-ft__news .ce-news__btn{min-width:150px;height:44px;padding:0 24px;border-radius:100px;background-color:var(--ft-accent);font-size:14px;font-weight:600}'
        .'.ce-ft__privacy{margin:40px 0 0;font-size:12px}.ce-ft__privacy a{font-weight:600;text-decoration:underline}'
        // Cartes
        .'.ce-ft__cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:32px;max-width:1440px;margin:0 auto;padding:56px 24px;text-align:center}'
        .'.ce-ft__card-icon{width:50px;height:48px;margin:0 auto 20px}'
        .'.ce-ft__card-title{margin:0;font-size:28px;line-height:1.2}.ce-ft__card-text{margin:8px 0 24px}'
        .'.ce-ft__btn{display:inline-flex;align-items:center;justify-content:center;min-width:150px;height:44px;padding:0 24px;border-radius:100px;background-color:var(--ft-accent);color:#fff;font-size:14px;font-weight:600;text-decoration:none;transition:opacity .2s}.ce-ft a.ce-ft__btn{color:#fff}.ce-ft__btn:hover{opacity:.88}'
        // Liens (accordéon)
        .'.ce-ft__links{max-width:1440px;margin:0 auto;padding:16px 24px 0}'
        .'.ce-ft__acc{max-width:810px;border-top:1px solid rgba(1,30,65,.5)}.ce-ft__acc:last-child{border-bottom:1px solid rgba(1,30,65,.5)}'
        .'.ce-ft__acc-title{display:flex;align-items:center;justify-content:space-between;padding:18px 12px;cursor:pointer;list-style:none;font-size:14px;text-transform:uppercase}'
        .'.ce-ft__acc-title::-webkit-details-marker{display:none}.ce-ft__acc-title::after{content:"+";font-size:22px;font-weight:300;line-height:1;transition:transform .2s}.ce-ft__acc[open] .ce-ft__acc-title::after{transform:rotate(45deg)}'
        .'.ce-ft__acc-body{display:flex;flex-direction:column;gap:8px;padding:0 12px 18px}.ce-ft__acc-body a{text-decoration:none}.ce-ft__acc-body a:hover{text-decoration:underline}'
        // Contact · paiement · réseaux
        .'.ce-ft__bottom{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:32px;max-width:1440px;margin:0 auto;padding:56px 24px 40px;text-align:center}'
        .'.ce-ft__bottom-title{margin:0 0 16px;font-size:20px;line-height:1.2}'
        .'.ce-ft__contact{display:flex;flex-direction:column;align-items:center;gap:4px}'
        .'.ce-ft__pay{display:flex;flex-wrap:wrap;justify-content:center;gap:8px}.ce-ft__pay img{width:35px;height:24px}'
        .'.ce-ft__social{display:flex;justify-content:center;gap:24px}.ce-ft__social a{display:block;transition:opacity .2s}.ce-ft__social a:hover{opacity:.6}.ce-ft__social img{width:24px;height:24px}'
        // Texte de référencement, copyright
        .'.ce-ft__seo{max-width:1440px;margin:0 auto;padding:0 24px 32px;font-size:12px;line-height:16px;text-align:justify}.ce-ft__seo p{margin:0}.ce-ft__seo a{text-decoration:underline}'
        .'.ce-ft__copy{padding:16px;border-top:1px solid rgba(1,30,65,.08);text-align:center;font-size:12px;color:rgba(1,30,65,.6)}'
        // Responsive: tablette, mobile
        .'@media (max-width:1023px){.ce-ft__perks{grid-template-columns:repeat(2,minmax(0,1fr));row-gap:32px}.ce-ft__cards,.ce-ft__bottom{grid-template-columns:minmax(0,1fr);gap:40px}.ce-ft__card-title{font-size:24px}.ce-ft__news .ce-news__title{font-size:28px}.ce-ft__acc{max-width:none}}'
        .'@media (max-width:639px){.ce-ft__perks{gap:24px 12px;padding:32px 16px}.ce-ft__perk-title{font-size:16px}.ce-ft__perk-text{font-size:13px}.ce-ft__news{padding:40px 16px 24px}.ce-ft__news .ce-news__title{font-size:24px}.ce-ft__news .ce-news__form{gap:16px;align-items:stretch}.ce-ft__news .ce-news__btn{width:100%}.ce-ft__privacy{margin-top:24px}.ce-ft__cards{padding:40px 16px}.ce-ft__card-title{font-size:22px}.ce-ft__links{padding:8px 16px 0}.ce-ft__acc-title{padding:16px 4px}.ce-ft__acc-body{padding:0 4px 16px}.ce-ft__bottom{padding:40px 16px 32px}.ce-ft__bottom-title{font-size:18px}.ce-ft__seo{padding:0 16px 24px;text-align:left}}';
}
