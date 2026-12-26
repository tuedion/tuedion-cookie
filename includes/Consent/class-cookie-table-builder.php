<?php
/**
 * Cookie_Table_Builder class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

use Tuedion\CookieConsent\Integrations\Adapters\WooCommerce_Adapter;
use Tuedion\CookieConsent\Integrations\Recipe_Registry;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds localized cookieTable specifications for CookieConsent v3 preferencesModal sections.
 *
 * Adheres strictly to international CMP & GDPR/ePrivacy standards (OneTrust, Cookiebot, Usercentrics):
 * ONLY cookies and tracking services that are actually present on this site (configured by admin
 * or detected by the site crawler) are declared to visitors. Unused catalogue presets are NEVER
 * displayed as ghost cookies.
 */
final class Cookie_Table_Builder {

	/**
	 * Localized table headers across 9 languages.
	 */
	private const HEADERS = array(
		'en' => array(
			'name'     => 'Cookie',
			'domain'   => 'Domain',
			'duration' => 'Duration',
			'desc'     => 'Description',
		),
		'tr' => array(
			'name'     => 'Çerez',
			'domain'   => 'Alan Adı',
			'duration' => 'Süre',
			'desc'     => 'Açıklama',
		),
		'de' => array(
			'name'     => 'Cookie',
			'domain'   => 'Domain',
			'duration' => 'Dauer',
			'desc'     => 'Beschreibung',
		),
		'fr' => array(
			'name'     => 'Cookie',
			'domain'   => 'Domaine',
			'duration' => 'Durée',
			'desc'     => 'Description',
		),
		'es' => array(
			'name'     => 'Cookie',
			'domain'   => 'Dominio',
			'duration' => 'Duración',
			'desc'     => 'Descripción',
		),
		'it' => array(
			'name'     => 'Cookie',
			'domain'   => 'Dominio',
			'duration' => 'Durata',
			'desc'     => 'Descrizione',
		),
		'nl' => array(
			'name'     => 'Cookie',
			'domain'   => 'Domein',
			'duration' => 'Bewaartermijn',
			'desc'     => 'Beschrijving',
		),
		'ar' => array(
			'name'     => 'ملف تعريف الارتباط',
			'domain'   => 'النطاق',
			'duration' => 'المدة',
			'desc'     => 'الوصف',
		),
		'ru' => array(
			'name'     => 'Файл cookie',
			'domain'   => 'Домен',
			'duration' => 'Срок действия',
			'desc'     => 'Описание',
		),
	);

	/**
	 * Localized duration labels across 9 languages.
	 */
	public const DURATIONS = array(
		'session'    => array(
			'en' => 'Session',
			'tr' => 'Oturum',
			'de' => 'Sitzung',
			'fr' => 'Session',
			'es' => 'Sesión',
			'it' => 'Sessione',
			'nl' => 'Sessie',
			'ar' => 'جلسة',
			'ru' => 'Сессия',
		),
		'1min'       => array(
			'en' => '1 minute',
			'tr' => '1 dakika',
			'de' => '1 Minute',
			'fr' => '1 minute',
			'es' => '1 minuto',
			'it' => '1 minuto',
			'nl' => '1 minuut',
			'ar' => 'دقيقة واحدة',
			'ru' => '1 минута',
		),
		'24h'        => array(
			'en' => '24 hours',
			'tr' => '24 saat',
			'de' => '24 Stunden',
			'fr' => '24 heures',
			'es' => '24 horas',
			'it' => '24 ore',
			'nl' => '24 uur',
			'ar' => '24 ساعة',
			'ru' => '24 часа',
		),
		'48h'        => array(
			'en' => '48 hours',
			'tr' => '48 saat',
			'de' => '48 Stunden',
			'fr' => '48 heures',
			'es' => '48 horas',
			'it' => '48 ore',
			'nl' => '48 uur',
			'ar' => '48 ساعة',
			'ru' => '48 часов',
		),
		'1m'         => array(
			'en' => '1 month',
			'tr' => '1 ay',
			'de' => '1 Monat',
			'fr' => '1 mois',
			'es' => '1 mes',
			'it' => '1 mese',
			'nl' => '1 maand',
			'ar' => 'شهر واحد',
			'ru' => '1 месяц',
		),
		'90d'        => array(
			'en' => '90 days',
			'tr' => '90 gün',
			'de' => '90 Tage',
			'fr' => '90 jours',
			'es' => '90 días',
			'it' => '90 giorni',
			'nl' => '90 dagen',
			'ar' => '90 يوماً',
			'ru' => '90 дней',
		),
		'180d'       => array(
			'en' => '6 months',
			'tr' => '6 ay',
			'de' => '6 Monate',
			'fr' => '6 mois',
			'es' => '6 meses',
			'it' => '6 mesi',
			'nl' => '6 maanden',
			'ar' => '6 أشهر',
			'ru' => '6 месяцев',
		),
		'347d'       => array(
			'en' => '347 days',
			'tr' => '347 gün',
			'de' => '347 Tage',
			'fr' => '347 jours',
			'es' => '347 días',
			'it' => '347 giorni',
			'nl' => '347 dagen',
			'ar' => '347 يومًا',
			'ru' => '347 дней',
		),
		'1y'         => array(
			'en' => '1 year',
			'tr' => '1 yıl',
			'de' => '1 Jahr',
			'fr' => '1 an',
			'es' => '1 año',
			'it' => '1 anno',
			'nl' => '1 jaar',
			'ar' => 'سنة واحدة',
			'ru' => '1 год',
		),
		'13m'        => array(
			'en' => '13 months',
			'tr' => '13 ay',
			'de' => '13 Monate',
			'fr' => '13 mois',
			'es' => '13 meses',
			'it' => '13 mesi',
			'nl' => '13 maanden',
			'ar' => '13 شهراً',
			'ru' => '13 месяцев',
		),
		'2y'         => array(
			'en' => '2 years',
			'tr' => '2 yıl',
			'de' => '2 Jahre',
			'fr' => '2 ans',
			'es' => '2 años',
			'it' => '2 anni',
			'nl' => '2 jaar',
			'ar' => 'سنتان',
			'ru' => '2 года',
		),
		'persistent' => array(
			'en' => 'Persistent',
			'tr' => 'Kalıcı',
			'de' => 'Dauerhaft',
			'fr' => 'Persistant',
			'es' => 'Persistente',
			'it' => 'Persistente',
			'nl' => 'Permanent',
			'ar' => 'دائم',
			'ru' => 'Постоянный',
		),
	);

	/**
	 * Resolve localized duration string from key.
	 *
	 * @param string|null $duration_key Duration key from the cookie database, or null.
	 * @param string      $lang         Language code.
	 */
	public static function resolve_duration( ?string $duration_key, string $lang ): string {
		$lang = strtolower( $lang );
		$key  = strtolower( trim( (string) $duration_key ) );
		if ( '' === $key || 'undefined' === $key ) {
			$key = 'session';
		}
		if ( isset( self::DURATIONS[ $key ] ) ) {
			return self::DURATIONS[ $key ][ $lang ] ?? self::DURATIONS[ $key ]['en'] ?? $key;
		}
		return ( null !== $duration_key && '' !== $duration_key && 'undefined' !== $duration_key )
			? (string) $duration_key
			: ( self::DURATIONS['session'][ $lang ] ?? 'Session' );
	}

	/**
	 * Cookies of the embed placeholders. IframeManager sets one for each provider that the visitor allows.
	 */
	private const EMBED_COOKIE = array(
		'domain_type' => 'current',
		'duration'    => '180d',
		'desc'        => array(
			'en' => 'Remembers that the visitor allowed embedded content from this provider.',
			'tr' => 'Ziyaretçinin bu sağlayıcının gömülü içeriğine izin verdiğini saklar.',
			'de' => 'Speichert, dass der Nutzer eingebettete Inhalte dieses Anbieters erlaubt hat.',
			'fr' => 'Mémorise que l\'utilisateur a autorisé le contenu intégré de ce fournisseur.',
			'es' => 'Recuerda que el usuario permitió el contenido incrustado de este proveedor.',
			'it' => 'Ricorda che l\'utente ha consentito i contenuti incorporati di questo fornitore.',
			'nl' => 'Onthoudt dat de gebruiker ingesloten inhoud van deze aanbieder heeft toegestaan.',
			'ar' => 'يتذكر أن المستخدم سمح بالمحتوى المضمّن من هذا المزود.',
			'ru' => 'Запоминает, что пользователь разрешил встроенный контент этого поставщика.',
		),
	);

	/**
	 * Cookies of the comment form of WordPress: comment_author_*, comment_author_email_* and comment_author_url_*.
	 */
	private const COMMENT_COOKIE = array(
		'domain_type' => 'current',
		'duration'    => '347d',
		'desc'        => array(
			'en' => 'Stores the name, email address or website of the visitor for the next comment. It is set only when the visitor ticks the checkbox for this in the comment form.',
			'tr' => 'Ziyaretçinin adını, e-posta adresini ya da web sitesini sonraki yorum için saklar. Yalnız ziyaretçi yorum formunda bilgilerini hatırlama kutusunu işaretlerse yazılır.',
			'de' => 'Speichert Name, E-Mail-Adresse oder Website des Besuchers für den nächsten Kommentar. Wird nur gesetzt, wenn der Besucher das Kästchen dafür im Kommentarformular ankreuzt.',
			'fr' => 'Mémorise le nom, l\'adresse e-mail ou le site web du visiteur pour le prochain commentaire. Déposé uniquement si le visiteur coche la case prévue dans le formulaire de commentaire.',
			'es' => 'Guarda el nombre, el correo electrónico o la web del visitante para el próximo comentario. Solo se crea si el visitante marca la casilla correspondiente en el formulario de comentarios.',
			'it' => 'Memorizza nome, indirizzo email o sito web del visitatore per il prossimo commento. Viene impostato solo se il visitatore seleziona l\'apposita casella nel modulo dei commenti.',
			'nl' => 'Bewaart naam, e-mailadres of website van de bezoeker voor de volgende reactie. Wordt alleen geplaatst als de bezoeker het vakje hiervoor in het reactieformulier aanvinkt.',
			'ar' => 'يحفظ اسم الزائر أو بريده الإلكتروني أو موقعه للتعليق التالي. لا يُنشأ إلا إذا حدد الزائر المربع المخصص لذلك في نموذج التعليق.',
			'ru' => 'Сохраняет имя, адрес электронной почты или сайт посетителя для следующего комментария. Создаётся, только если посетитель отметил соответствующий флажок в форме комментария.',
		),
	);

	/**
	 * Multilingual Cookie Knowledge Base / Dictionary for enriching declared cookies.
	 *
	 * @var array<string, array{domain_type: string, duration: string, desc: array<string, string>}>
	 */
	public const COOKIE_DICTIONARY = array(
		// 1. Core Platform & Necessary
		'_GRECAPTCHA'               => array(
			'domain_type' => 'current',
			'duration'    => '180d',
			'desc'        => array(
				'en' => 'Google reCAPTCHA bot prevention and form security.',
				'tr' => 'Google reCAPTCHA bot koruması ve form güvenliği.',
				'de' => 'Google reCAPTCHA Bot-Schutz und Formularsicherheit.',
				'fr' => 'Protection contre les robots et sécurité des formulaires Google reCAPTCHA.',
				'es' => 'Protección contra bots y seguridad de formularios de Google reCAPTCHA.',
				'it' => 'Protezione bot e sicurezza dei moduli di Google reCAPTCHA.',
				'nl' => 'Google reCAPTCHA bot-preventie en formulierbeveiliging.',
				'ar' => 'حماية من الروبوتات وأمان النماذج عبر Google reCAPTCHA.',
				'ru' => 'Защита от ботов и безопасность форм Google reCAPTCHA.',
			),
		),
		'_grecaptcha'               => array(
			'domain_type' => 'current',
			'duration'    => '180d',
			'desc'        => array(
				'en' => 'Google reCAPTCHA bot prevention and form security.',
				'tr' => 'Google reCAPTCHA bot koruması ve form güvenliği.',
				'de' => 'Google reCAPTCHA Bot-Schutz und Formularsicherheit.',
				'fr' => 'Protection contre les robots et sécurité des formulaires Google reCAPTCHA.',
				'es' => 'Protección contra bots y seguridad de formularios de Google reCAPTCHA.',
				'it' => 'Protezione bot e sicurezza dei moduli di Google reCAPTCHA.',
				'nl' => 'Google reCAPTCHA bot-preventie en formulierbeveiliging.',
				'ar' => 'حماية من الروبوتات وأمان النماذج عبر Google reCAPTCHA.',
				'ru' => 'Защита от ботов и безопасность форм Google reCAPTCHA.',
			),
		),
		'cc_cookie'                 => array(
			'domain_type' => 'current',
			'duration'    => '180d',
			'desc'        => array(
				'en' => 'Stores visitor cookie consent choices, category permissions, and revision status.',
				'tr' => 'Kullanıcının çerez izin tercihlerini ve revizyon durumunu saklar.',
				'de' => 'Speichert die Cookie-Einwilligungsentscheidungen des Nutzers.',
				'fr' => 'Enregistre les choix de consentement des cookies de l\'utilisateur.',
				'es' => 'Guarda las preferencias de consentimiento de cookies del usuario.',
				'it' => 'Memorizza le preferenze di consenso ai cookie dell\'utente.',
				'nl' => 'Bewaart de keuzes van de gebruiker voor cookie-toestemming.',
				'ar' => 'يخزن خيارات موافقة المستخدم على ملفات تعريف الارتباط.',
				'ru' => 'Сохраняет выбор согласия пользователя на использование файлов cookie.',
			),
		),
		'im_youtube'                => self::EMBED_COOKIE,
		'im_vimeo'                  => self::EMBED_COOKIE,
		'im_google-maps'            => self::EMBED_COOKIE,
		'woocommerce_items_in_cart' => array(
			'domain_type' => 'current',
			'duration'    => 'session',
			'desc'        => array(
				'en' => 'Helps WooCommerce determine when cart contents and session change.',
				'tr' => 'Sepet içeriğinin ve oturumun ne zaman değiştiğini takip eder.',
				'de' => 'Hilft WooCommerce festzustellen, wann sich der Warenkorbinhalt ändert.',
				'fr' => 'Aide WooCommerce à déterminer quand le panier change.',
				'es' => 'Ayuda a WooCommerce a determinar cuándo cambia el contenido del carrito.',
				'it' => 'Aiuta WooCommerce a determinare le modifiche al carrello.',
				'nl' => 'Helpt WooCommerce te bepalen wanneer de winkelwageninhoud verandert.',
				'ar' => 'يساعد ووكومرس على تحديد وقت تغير محتويات سلة التسوق.',
				'ru' => 'Помогает WooCommerce определять изменения содержимого корзины.',
			),
		),
		'wp_woocommerce_session_*'  => array(
			'domain_type' => 'current',
			'duration'    => '48h',
			'desc'        => array(
				'en' => 'Contains a unique code for each customer to find cart data in the database.',
				'tr' => 'Her müşteri için sepetteki sipariş verilerini eşleştiren benzersiz kod içerir.',
				'de' => 'Enthält einen eindeutigen Code für jeden Kunden, um Warenkorbdaten zu finden.',
				'fr' => 'Contient un identifiant unique pour lier le panier du client en base de données.',
				'es' => 'Contiene un código único para cada cliente para vincular los datos del carrito.',
				'it' => 'Contiene un codice univoco per ciascun cliente per trovare i dati del carrello.',
				'nl' => 'Bevat een unieke code voor elke klant om winkelwagengegevens te koppelen.',
				'ar' => 'يحتوي على رمز فريد لكل عميل لمطابقة بيانات السلة.',
				'ru' => 'Содержит уникальный код для связывания данных корзины покупателя.',
			),
		),
		'woocommerce_cart_hash'     => array(
			'domain_type' => 'current',
			'duration'    => 'session',
			'desc'        => array(
				'en' => 'Cryptographic hash of the shopping basket to prevent stale checkout cache.',
				'tr' => 'Sepet içeriğinin şifrelenmiş özeti; önbellek çakışmalarını önler.',
				'de' => 'Kryptografischer Hash des Warenkorbs zur Vermeidung von Cache-Problemen.',
				'fr' => 'Empreinte cryptographique du panier pour éviter les conflits de cache.',
				'es' => 'Hash criptográfico del carrito para evitar conflictos de caché.',
				'it' => 'Hash crittografico del carrello per evitare conflitti di cache.',
				'nl' => 'Cryptografische hash van de winkelwagen om cacheproblemen te voorkomen.',
				'ar' => 'تجزئة تشفيرية لسلة التسوق لتجنب أخطاء التخزين المؤقت.',
				'ru' => 'Хеш корзины для предотвращения конфликтов кеширования.',
			),
		),
		'sbjs_'                     => array(
			'domain_type' => 'current',
			'duration'    => 'session',
			'desc'        => array(
				'en' => 'WooCommerce order attribution: the campaign or website that brought the visitor to the shop.',
				'tr' => 'WooCommerce sipariş kaynağı: ziyaretçiyi mağazaya getiren kampanya veya site.',
				'de' => 'WooCommerce-Bestellzuordnung: die Kampagne oder Website, über die der Besucher in den Shop kam.',
				'fr' => 'Attribution des commandes WooCommerce : la campagne ou le site qui a amené le visiteur à la boutique.',
				'es' => 'Atribución de pedidos de WooCommerce: la campaña o el sitio web que llevó al visitante a la tienda.',
				'it' => 'Attribuzione degli ordini WooCommerce: la campagna o il sito che ha portato il visitatore al negozio.',
				'nl' => 'WooCommerce-bestelherkomst: de campagne of website die de bezoeker naar de winkel bracht.',
				'ar' => 'مصدر الطلب في ووكومرس: الحملة أو الموقع الذي أوصل الزائر إلى المتجر.',
				'ru' => 'Источник заказа WooCommerce: кампания или сайт, с которого посетитель пришёл в магазин.',
			),
		),

		// 2. Language & Functionality
		'pll_language'              => array(
			'domain_type' => 'current',
			'duration'    => '1y',
			'desc'        => array(
				'en' => 'Remembers visitor chosen language preference across site visits.',
				'tr' => 'Ziyaretçinin seçtiği dil tercihini sonraki ziyaretlerde hatırlar.',
				'de' => 'Speichert die vom Besucher gewählte Spracheinstellung.',
				'fr' => 'Mémorise la préférence linguistique choisie par le visiteur.',
				'es' => 'Recuerda la preferencia de idioma seleccionada por el visitante.',
				'it' => 'Ricorda la preferenza di lingua selezionata dal visitatore.',
				'nl' => 'Onthoudt de door de bezoeker gekozen taalvoorkeur.',
				'ar' => 'يتذكر تفضيل اللغة الذي اختاره الزائر.',
				'ru' => 'Запоминает выбранный язык сайта.',
			),
		),
		'_icl_visitor_lang_js'      => array(
			'domain_type' => 'current',
			'duration'    => '24h',
			'desc'        => array(
				'en' => 'Stores visitor redirect language for WPML multilingual navigation.',
				'tr' => 'WPML çok dilli yönlendirmeler için ziyaretçi dilini saklar.',
				'de' => 'Speichert die Besuchersprache für WPML-Weiterleitungen.',
				'fr' => 'Enregistre la langue du visiteur pour les redirections WPML.',
				'es' => 'Guarda el idioma del visitante para redirecciones WPML.',
				'it' => 'Memorizza la lingua del visitatore per i reindirizzamenti WPML.',
				'nl' => 'Bewaart de taal van de bezoeker voor WPML-doorverwijzingen.',
				'ar' => 'يخزن لغة الزائر لإعادة توجيه WPML متعدد اللغات.',
				'ru' => 'Сохраняет язык посетителя для перенаправлений WPML.',
			),
		),

		// 3. Analytics
		'_ga'                       => array(
			'domain_type' => 'current',
			'duration'    => '2y',
			'desc'        => array(
				'en' => 'Google Analytics identifier used to distinguish unique visitors.',
				'tr' => 'Google Analytics tekil ziyaretçileri ayırt etmek için benzersiz kimlik saklar.',
				'de' => 'Google Analytics-Identifikator zur Unterscheidung einzelner Besucher.',
				'fr' => 'Identifiant Google Analytics permettant de distinguer les visiteurs uniques.',
				'es' => 'Identificador de Google Analytics utilizado para distinguir visitantes únicos.',
				'it' => 'Identificatore di Google Analytics per distinguere i visitatori unici.',
				'nl' => 'Google Analytics-ID om unieke bezoekers te onderscheiden.',
				'ar' => 'معرف غوغل أناليتكس لتمييز الزوار الفريدين.',
				'ru' => 'Идентификатор Google Analytics для различения уникальных посетителей.',
			),
		),
		'_gid'                      => array(
			'domain_type' => 'current',
			'duration'    => '24h',
			'desc'        => array(
				'en' => 'Used by Google Analytics to persist session state over a 24-hour window.',
				'tr' => 'Google Analytics oturum durumunu 24 saatlik pencerede takip etmek için kullanılır.',
				'de' => 'Wird von Google Analytics verwendet, um den Sitzungsstatus über 24 Stunden zu speichern.',
				'fr' => 'Utilisé par Google Analytics pour maintenir la session sur 24 heures.',
				'es' => 'Utilizado por Google Analytics para mantener la sesión durante 24 horas.',
				'it' => 'Utilizzato da Google Analytics per mantenere la sessione per 24 ore.',
				'nl' => 'Gebruikt door Google Analytics om de sessiestatus 24 uur vast te houden.',
				'ar' => 'يستخدمه غوغل أناليتكس للحفاظ على حالة الجلسة خلال 24 ساعة.',
				'ru' => 'Используется Google Analytics для отслеживания сессии в течение 24 часов.',
			),
		),
		'_ga_*'                     => array(
			'domain_type' => 'current',
			'duration'    => '2y',
			'desc'        => array(
				'en' => 'Maintains session state and campaign parameters for Google Analytics 4.',
				'tr' => 'Google Analytics 4 oturum durumunu ve kampanya verilerini takip eder.',
				'de' => 'Speichert den Sitzungsstatus und Kampagnendaten für Google Analytics 4.',
				'fr' => 'Maintient l\'état de la session et les données de campagne pour Google Analytics 4.',
				'es' => 'Mantiene el estado de la session y datos de campaña para Google Analytics 4.',
				'it' => 'Mantiene lo stato della sessione e i parametri di campagna per GA4.',
				'nl' => 'Behoudt de sessiestatus en campagneparameters voor Google Analytics 4.',
				'ar' => 'يحافظ على حالة الجلسة ومعلمات الحملة لـ GA4.',
				'ru' => 'Сохраняет состояние сессии для Google Analytics 4.',
			),
		),
		'_gat'                      => array(
			'domain_type' => 'current',
			'duration'    => '1min',
			'desc'        => array(
				'en' => 'Used to throttle request rate to Google Analytics servers on high-traffic sites.',
				'tr' => 'Google Analytics sunucularına giden istek oranını sınırlamak için kullanılır.',
				'de' => 'Dient zur Drosselung der Anfragerate an die Google Analytics-Server.',
				'fr' => 'Utilisé pour limiter le taux de requêtes vers les serveurs Google Analytics.',
				'es' => 'Utilizado para limitar la tasa de peticiones a los servidores de GA.',
				'it' => 'Utilizzato per limitare la frequenza delle richieste ai server GA.',
				'nl' => 'Gebruikt om de verzoeksnelheid naar Google Analytics-servers te beperken.',
				'ar' => 'يُستخدم لتحديد معدل الطلبات إلى خوادم غوغل أناليتكس.',
				'ru' => 'Используется для ограничения частоты запросов к Google Analytics.',
			),
		),
		'_gcl_au'                   => array(
			'domain_type' => 'current',
			'duration'    => '90d',
			'desc'        => array(
				'en' => 'Used by Google Tag Manager and AdSense to store conversion experiments.',
				'tr' => 'Google Tag Manager ve AdSense dönüşüm deneylerini saklar.',
				'de' => 'Wird von Google Tag Manager für Conversion-Experimente verwendet.',
				'fr' => 'Utilisé par GTM pour mesurer l\'efficacité des conversions publicitaires.',
				'es' => 'Utilizado por GTM para almacenar experimentos de conversión.',
				'it' => 'Utilizzato da GTM per memorizzare esperimenti di conversione.',
				'nl' => 'Gebruikt door GTM om conversie-experimenten op te slaan.',
				'ar' => 'يستخدمه غوغل تاج مانجر لتخزين تجارب التحويل.',
				'ru' => 'Используется Google Tag Manager для отслеживания конверсий.',
			),
		),
		'_clck'                     => array(
			'domain_type' => 'current',
			'duration'    => '1y',
			'desc'        => array(
				'en' => 'Microsoft Clarity cookie persisting user ID and heatmap session unique to site.',
				'tr' => 'Microsoft Clarity kullanıcı kimliğini ve ısı haritası oturumunu saklar.',
				'de' => 'Microsoft Clarity-Cookie zur Speicherung der Nutzer-ID für Heatmaps.',
				'fr' => 'Cookie Microsoft Clarity pour l\'analyse comportementale et cartes de chaleur.',
				'es' => 'Cookie de Microsoft Clarity para análisis de comportamiento y mapas de calor.',
				'it' => 'Cookie di Microsoft Clarity per analisi comportamentale e mappe di calore.',
				'nl' => 'Microsoft Clarity-cookie voor gedragsanalyse en heatmaps.',
				'ar' => 'ملف تعريف ارتباط مايكروسوفت كلاريتي لتحليل السلوك والخرائط الحرارية.',
				'ru' => 'Файл cookie Microsoft Clarity для записи сессий и тепловых карт.',
			),
		),
		'_clsk'                     => array(
			'domain_type' => 'current',
			'duration'    => '24h',
			'desc'        => array(
				'en' => 'Connects multiple page views by a user into a single Clarity session record.',
				'tr' => 'Birden fazla sayfa görüntülemesini tek bir Clarity oturumunda birleştirir.',
				'de' => 'Verbindet mehrere Seitenaufrufe zu einer einzigen Clarity-Sitzung.',
				'fr' => 'Relie plusieurs vues de page en un enregistrement de session Clarity.',
				'es' => 'Conecta múltiples vistas de página en una sola sesión de Clarity.',
				'it' => 'Collega più visualizzazioni di pagina in una singola sessione Clarity.',
				'nl' => 'Voegt meerdere paginaweergaven samen in één Clarity-sessie.',
				'ar' => 'يدمج مشاهدات الصفحات المتعددة في جلسة كلاريتي واحدة.',
				'ru' => 'Объединяет просмотры страниц в одну сессию Clarity.',
			),
		),
		'_hjSessionUser_*'          => array(
			'domain_type' => 'current',
			'duration'    => '1y',
			'desc'        => array(
				'en' => 'Hotjar cookie that persists user journey and unique ID across visits.',
				'tr' => 'Hotjar kullanıcı kimliğini ve gezinme geçmişini saklar.',
				'de' => 'Hotjar-Cookie zur Speicherung der Nutzer-ID über Besuche hinweg.',
				'fr' => 'Cookie Hotjar conservant l\'identifiant utilisateur entre les visites.',
				'es' => 'Cookie de Hotjar que persiste el ID de usuario entre visitas.',
				'it' => 'Cookie Hotjar che memorizza l\'ID utente tra le visite.',
				'nl' => 'Hotjar-cookie die het gebruikers-ID tussen bezoeken bewaart.',
				'ar' => 'ملف تعريف ارتباط هوتجار لحفظ معرف المستخدم عبر الزيارات.',
				'ru' => 'Файл cookie Hotjar для сохранения идентификатора пользователя.',
			),
		),

		// 4. Marketing
		'_fbp'                      => array(
			'domain_type' => 'current',
			'duration'    => '90d',
			'desc'        => array(
				'en' => 'Meta (Facebook) Pixel cookie for conversion tracking and personalized ad delivery.',
				'tr' => 'Meta (Facebook) Pixel dönüşüm takibi ve reklam kişiselleştirmesi için kullanılır.',
				'de' => 'Meta (Facebook) Pixel-Cookie zur Conversion-Messung und Werbeanpassung.',
				'fr' => 'Cookie Meta (Facebook) Pixel pour le suivi des conversions publicitaires.',
				'es' => 'Cookie de Meta (Facebook) Pixel para seguimiento de conversiones y anuncios.',
				'it' => 'Cookie Meta (Facebook) Pixel per il tracciamento delle conversioni pubblicitarie.',
				'nl' => 'Meta (Facebook) Pixel-cookie voor conversiemeting en advertenties.',
				'ar' => 'ملف تعريف ارتباط ميتا (فيسبوك) لتتبع التحويلات والإعلانات المخصصة.',
				'ru' => 'Файл cookie Meta (Facebook) Pixel для отслеживания конверсий и рекламы.',
			),
		),
		'_fbc'                      => array(
			'domain_type' => 'current',
			'duration'    => '90d',
			'desc'        => array(
				'en' => 'Stores last click identifier for Meta conversion attribution and retargeting.',
				'tr' => 'Meta reklam tıklama kimliğini ve dönüşüm ilişkilendirmesini saklar.',
				'de' => 'Speichert den letzten Klick-Identifikator für Meta-Werbezuordnungen.',
				'fr' => 'Enregistre le dernier clic pour l\'attribution publicitaire Meta.',
				'es' => 'Guarda el identificador de clic para atribución de anuncios Meta.',
				'it' => 'Memorizza l\'identificatore dell\'ultimo clic per l\'attribuzione Meta.',
				'nl' => 'Bewaart de laatste klik-ID voor Meta-conversietoewijzing.',
				'ar' => 'يخزن معرف النقرة الأخيرة لإسناد إعلانات ميتا.',
				'ru' => 'Сохраняет идентификатор клика для атрибуции рекламы Meta.',
			),
		),
		'VISITOR_INFO1_LIVE'        => array(
			'domain_type' => 'youtube.com',
			'duration'    => '180d',
			'desc'        => array(
				'en' => 'Estimates bandwidth on pages with embedded YouTube video players.',
				'tr' => 'Gömülü YouTube video oynatıcılarında bant genişliğini ölçer.',
				'de' => 'Schätzt die Bandbreite auf Seiten mit eingebetteten YouTube-Videos.',
				'fr' => 'Mesure la bande passante sur les pages intégrant des vidéos YouTube.',
				'es' => 'Estima el ancho de banda en páginas con reproductores de YouTube.',
				'it' => 'Stima la larghezza di banda nelle pagine con video YouTube incorporati.',
				'nl' => 'Schat de bandbreedte op pagina\'s met ingesloten YouTube-video\'s.',
				'ar' => 'يقيس النطاق الترددي على الصفحات التي تتضمن مقاطع يوتيوب.',
				'ru' => 'Оценивает пропускную способность для встроенных видео YouTube.',
			),
		),
		'YSC'                       => array(
			'domain_type' => 'youtube.com',
			'duration'    => 'session',
			'desc'        => array(
				'en' => 'Stores unique identifier to track statistics of viewed embedded YouTube videos.',
				'tr' => 'Gömülü YouTube videolarının görüntüleme istatistiklerini takip eder.',
				'de' => 'Speichert eine ID zur Erfassung von Statistiken angesehener Videos.',
				'fr' => 'Enregistre un identifiant pour suivre les statistiques de visionnage YouTube.',
				'es' => 'Guarda un ID único para registrar estadísticas de vídeos vistos en YouTube.',
				'it' => 'Memorizza un ID per tracciare le statistiche dei video visualizzati.',
				'nl' => 'Slaat een unieke ID op voor statistieken van bekeken YouTube-video\'s.',
				'ar' => 'يخزن معرفاً فريداً لتتبع إحصائيات مقاطع فيديو يوتيوب المشاهدة.',
				'ru' => 'Сохраняет уникальный ID для статистики просмотров видео YouTube.',
			),
		),
		'_ttp'                      => array(
			'domain_type' => 'current',
			'duration'    => '13m',
			'desc'        => array(
				'en' => 'Tracks performance of TikTok advertising campaigns and visitor event actions.',
				'tr' => 'TikTok reklam kampanyalarının performansını ve dönüşümlerini ölçer.',
				'de' => 'TikTok Pixel-Cookie zur Messung von Werbekampagnen und Aktionen.',
				'fr' => 'Mesure la performance des campagnes publicitaires et événements TikTok.',
				'es' => 'Mide el rendimiento de campañas y acciones de eventos de TikTok.',
				'it' => 'Misura le prestazioni delle campagne e azioni pubblicitarie TikTok.',
				'nl' => 'Meet de prestaties van TikTok-advertentiecampagnes en acties.',
				'ar' => 'يقيس أداء حملات تيك توك الإعلانية وإجراءات الزوار.',
				'ru' => 'Оценивает эффективность рекламных кампаний TikTok Pixel.',
			),
		),
	);

	/**
	 * The entry of the dictionary for a cookie.
	 *
	 * @param string $name Cookie name.
	 * @return array{domain_type: string, duration: string, desc: array<string, string>}|null
	 */
	public static function find_entry( string $name ): ?array {
		return self::COOKIE_DICTIONARY[ $name ] ?? ( str_starts_with( $name, 'comment_author_' ) ? self::COMMENT_COOKIE : null );
	}

	/**
	 * Build cookieTable structure for a specific category and language.
	 *
	 * @param string $category_id Category ID.
	 * @param string $lang_code   Language code.
	 * @return array{caption: string, headers: array<string, string>, body: list<array<string, string>>}|null
	 */
	public static function build( string $category_id, string $lang_code ): ?array {
		$lang    = strtolower( $lang_code );
		$headers = self::HEADERS[ $lang ] ?? self::HEADERS['en'];

		$current_domain = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $current_domain ) || empty( $current_domain ) ) {
			$current_domain = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : 'localhost';
		}

		$settings = Repository::get_settings();
		$body     = array();
		$seen     = array();

		// ---------------------------------------------------------------------
		// 1. CORE PLATFORM COOKIES (Only for strictly necessary or active CMS plugins)
		// ---------------------------------------------------------------------
		if ( 'necessary' === $category_id ) {
			// The browser script makes placeholders also when the setting "Iframe / Video Blocking" is off.
			$core_necessary = array( 'cc_cookie', 'im_youtube', 'im_vimeo', 'im_google-maps' );
			// The other embeds only when the site owner has added them.
			$configured_ids = array_column( (array) ( $settings['services'] ?? array() ), 'id' );
			foreach ( array_intersect( array_keys( Iframe_Enforcer::get_other_embeds() ), $configured_ids ) as $embed_id ) {
				$core_necessary[] = 'im_' . $embed_id;
			}

			// Strictly Necessary platform cookies (Architecture Rule #19: admin session cookies are never declared to visitors).

			if ( WooCommerce_Adapter::is_active() || class_exists( 'WooCommerce' ) ) {
				$core_necessary[] = 'woocommerce_items_in_cart';
				$core_necessary[] = 'wp_woocommerce_session_*';
				$core_necessary[] = 'woocommerce_cart_hash';
			}

			foreach ( $core_necessary as $name ) {
				if ( isset( $seen[ $name ] ) ) {
					continue;
				}
				$seen[ $name ] = true;
				$dict          = self::COOKIE_DICTIONARY[ $name ] ?? ( str_starts_with( $name, 'im_' ) ? self::EMBED_COOKIE : null );
				$desc          = $dict['desc'][ $lang ] ?? $dict['desc']['en'] ?? __( 'Essential system cookie.', 'tuedion-cookie' );
				$dur_key       = $dict['duration'] ?? 'session';
				$body[]        = array(
					'name'     => $name,
					'domain'   => $current_domain,
					'duration' => self::resolve_duration( $dur_key, $lang ),
					'desc'     => $desc,
				);
			}
		}

		// The WooCommerce scripts that record the source of an order wait for consent (see Service_Registry).
		if ( WooCommerce_Adapter::has_order_attribution() && Cookie_Rules::get_category( 'sbjs_*' ) === $category_id ) {
			$seen['sbjs_'] = true;
			$dict          = self::COOKIE_DICTIONARY['sbjs_'];
			$body[]        = array(
				'name'     => 'sbjs_*',
				'domain'   => $current_domain,
				'duration' => self::resolve_duration( $dict['duration'], $lang ),
				'desc'     => $dict['desc'][ $lang ] ?? $dict['desc']['en'],
			);
		}

		// The language cookies of Polylang and WPML.
		foreach ( Cookie_Rules::get_language_cookies() as $name => $dur_key ) {
			if ( Cookie_Rules::get_category( $name ) !== $category_id ) {
				continue;
			}
			$seen[ $name ] = true;
			$dict          = self::COOKIE_DICTIONARY[ $name ] ?? null;
			$body[]        = array(
				'name'     => $name,
				'domain'   => $current_domain,
				'duration' => self::resolve_duration( $dict['duration'] ?? $dur_key, $lang ),
				'desc'     => $dict['desc'][ $lang ] ?? $dict['desc']['en'] ?? __( 'Stores chosen language.', 'tuedion-cookie' ),
			);
		}

		// ---------------------------------------------------------------------
		// 2. CONFIGURED TRACKING SERVICES ($settings['services'])
		// ---------------------------------------------------------------------
		$configured_services = (array) ( $settings['services'] ?? array() );

		foreach ( $configured_services as $svc ) {
			if ( ! is_array( $svc ) ) {
				continue;
			}
			$svc_id = (string) ( $svc['id'] ?? '' );
			$recipe = Recipe_Registry::get( $svc_id );

			// Determine cookies to declare for this service.
			$cookie_names = array();
			if ( ! empty( $svc['cookies'] ) && is_array( $svc['cookies'] ) ) {
				$cookie_names = $svc['cookies'];
			} elseif ( ! empty( $recipe['auto_clear'] ) ) {
				$cookie_names = (array) $recipe['auto_clear'];
			}

			foreach ( $cookie_names as $raw ) {
				$clean_name = Cookie_Rules::to_name( (string) $raw );
				if ( '' === $clean_name || isset( $seen[ $clean_name ] ) || Cookie_Rules::get_category( $clean_name ) !== $category_id ) {
					continue;
				}

				// WordPress authentication & admin session cookies must NEVER be declared in public visitor cookie tables (Architecture Rule #19).
				if ( str_starts_with( $clean_name, 'wordpress_' ) || str_starts_with( $clean_name, 'wp-settings-' ) ) {
					continue;
				}

				$seen[ $clean_name ] = true;

				// Lookup in multilingual dictionary.
				$dict = self::find_entry( $clean_name );
				if ( null !== $dict ) {
					$desc    = $dict['desc'][ $lang ] ?? $dict['desc']['en'] ?? '';
					$domain  = 'current' === $dict['domain_type'] ? $current_domain : $dict['domain_type'];
					$dur_key = $dict['duration'] ?? '1y';
				} else {
					/* translators: %s: Service name or identifier */
					$fallback_desc = sprintf( __( 'Cookie used by %s.', 'tuedion-cookie' ), $svc['label'] ?? $svc_id );
					$desc          = (string) ( $recipe['description'] ?? $fallback_desc );
					$domain        = $current_domain;
					$dur_key       = (string) ( $recipe['duration'] ?? '1y' );
				}

				$body[] = array(
					'name'     => $clean_name,
					'domain'   => $domain,
					'duration' => self::resolve_duration( $dur_key, $lang ),
					'desc'     => $desc,
				);
			}
		}

		// ---------------------------------------------------------------------
		// 3. SCANNED & DETECTED COOKIES / SERVICES (Live site discovery)
		// ---------------------------------------------------------------------
		foreach ( Cookie_Rules::get_scanned_cookies() as $dc ) {
			$name = $dc['name'];
			if ( $dc['category'] !== $category_id || isset( $seen[ $name ] ) ) {
				continue;
			}
			// One row stands for all cookies of the WooCommerce order attribution.
			if ( str_starts_with( $name, 'sbjs_' ) && WooCommerce_Adapter::has_order_attribution() ) {
				continue;
			}

			// WordPress authentication & admin session cookies must NEVER be declared in public visitor cookie tables (Architecture Rule #19).
			if ( str_starts_with( $name, 'wordpress_' ) || str_starts_with( $name, 'wp-settings-' ) ) {
				continue;
			}

			$seen[ $name ] = true;

			// Check dictionary for translated description first.
			$dict = self::find_entry( $name );
			if ( null !== $dict ) {
				$desc    = $dict['desc'][ $lang ] ?? $dict['desc']['en'] ?? '';
				$domain  = 'current' === $dict['domain_type'] ? $current_domain : $dict['domain_type'];
				$dur_key = $dict['duration'] ?? 'session';
			} else {
				$desc    = '' !== $dc['description'] ? $dc['description'] : ( 'necessary' === $category_id ? __( 'Essential system cookie.', 'tuedion-cookie' ) : __( 'Detected tracking cookie.', 'tuedion-cookie' ) );
				$domain  = '' !== $dc['domain'] ? $dc['domain'] : $current_domain;
				$dur_key = '' !== $dc['duration'] ? $dc['duration'] : 'session';
			}

			$body[] = array(
				'name'     => $name,
				'domain'   => $domain,
				'duration' => self::resolve_duration( $dur_key, $lang ),
				'desc'     => $desc,
			);
		}

		// Enforce strict Architecture Rule #19: No admin/auth cookies in public tables.
		$body = array_values(
			array_filter(
				$body,
				static function ( array $row ): bool {
					$row_name = strtolower( trim( (string) ( $row['name'] ?? '' ) ) );
					return '' !== $row_name && ! str_starts_with( $row_name, 'wordpress_' ) && ! str_starts_with( $row_name, 'wp-settings-' );
				}
			)
		);

		// ---------------------------------------------------------------------
		// 4. ZERO-GHOST VERIFICATION: Return null if category has no active cookies
		// ---------------------------------------------------------------------
		if ( empty( $body ) ) {
			return null;
		}

		/**
		 * Filter generated cookie table rows.
		 *
		 * @param list<array<string, string>> $body
		 * @param string $category_id
		 * @param string $lang_code
		 */
		$body = (array) apply_filters( 'tuedion_cookie_table_body', $body, $category_id, $lang_code );

		// Re-enforce strict Architecture Rule #19 and Zero-Ghost after external filters.
		$body = array_values(
			array_filter(
				$body,
				static function ( array $row ): bool {
					$row_name = strtolower( trim( (string) ( $row['name'] ?? '' ) ) );
					return '' !== $row_name && ! str_starts_with( $row_name, 'wordpress_' ) && ! str_starts_with( $row_name, 'wp-settings-' );
				}
			)
		);

		if ( empty( $body ) ) {
			return null;
		}

		$caption = ( 'tr' === $lang )
			? 'Bu kategoride kullanılan çerezlerin listesi'
			: 'List of cookies used in this category';

		return array(
			'caption' => $caption,
			'headers' => $headers,
			'body'    => $body,
		);
	}
}
