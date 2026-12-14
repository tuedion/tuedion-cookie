<?php
/**
 * Language_Packs class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\I18n;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built-in production-grade language packs for 9 major languages.
 * Covers consentModal and preferencesModal with localized category sections.
 */
final class Language_Packs {

	public const SUPPORTED_LANGUAGES = array(
		'en' => array(
			'name'   => 'English',
			'native' => 'English',
			'dir'    => 'ltr',
		),
		'tr' => array(
			'name'   => 'Turkish',
			'native' => 'Türkçe',
			'dir'    => 'ltr',
		),
		'de' => array(
			'name'   => 'German',
			'native' => 'Deutsch',
			'dir'    => 'ltr',
		),
		'fr' => array(
			'name'   => 'French',
			'native' => 'Français',
			'dir'    => 'ltr',
		),
		'es' => array(
			'name'   => 'Spanish',
			'native' => 'Español',
			'dir'    => 'ltr',
		),
		'it' => array(
			'name'   => 'Italian',
			'native' => 'Italiano',
			'dir'    => 'ltr',
		),
		'nl' => array(
			'name'   => 'Dutch',
			'native' => 'Nederlands',
			'dir'    => 'ltr',
		),
		'ar' => array(
			'name'   => 'Arabic',
			'native' => 'العربية',
			'dir'    => 'rtl',
		),
		'ru' => array(
			'name'   => 'Russian',
			'native' => 'Русский',
			'dir'    => 'ltr',
		),
	);

	/**
	 * Check if a language code is directly supported by built-in packs.
	 *
	 * @param string $lang_code Language code.
	 */
	public static function is_supported( string $lang_code ): bool {
		return array_key_exists( strtolower( $lang_code ), self::SUPPORTED_LANGUAGES );
	}

	/**
	 * Get dictionary for a specific language or return English fallback.
	 *
	 * @param string                     $lang_code  Language code.
	 * @param list<array<string, mixed>> $categories Optional. Categories to add as modal sections. Default empty array.
	 * @return array<string, mixed>
	 */
	public static function get_pack( string $lang_code, array $categories = array() ): array {
		$code  = strtolower( $lang_code );
		$packs = self::get_all( $categories );

		return $packs[ $code ] ?? $packs['en'];
	}

	/**
	 * Build all 9 language packs populated with dynamic category sections.
	 *
	 * @param list<array<string, mixed>> $categories Optional. Categories to add as modal sections. Default empty array.
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all( array $categories = array() ): array {
		$packs = array(
			// 1. ENGLISH (EN)
			'en' => array(
				'consentModal'     => array(
					'title'              => 'We value your privacy',
					'description'        => 'This site uses cookies to optimize your experience, analyze traffic, and display personalized content.',
					'acceptAllBtn'       => 'Accept All',
					'acceptNecessaryBtn' => 'Reject Non-Essential',
					'showPreferencesBtn' => 'Manage Preferences',
					'footer'             => self::build_footer( 'en' ),
				),
				'preferencesModal' => array(
					'title'               => 'Privacy Preference Center',
					'acceptAllBtn'        => 'Accept All',
					'acceptNecessaryBtn'  => 'Reject All',
					'savePreferencesBtn'  => 'Save Preferences',
					'closeIconLabel'      => 'Close Modal',
					'serviceCounterLabel' => 'Service|Services',
					'sections'            => self::build_sections( 'en', $categories ),
				),
			),

			// 2. TURKISH (TR)
			'tr' => array(
				'consentModal'     => array(
					'title'              => 'Gizliliğinize Değer Veriyoruz',
					'description'        => 'Web sitemizde deneyiminizi geliştirmek, site trafiğini analiz etmek ve kişiselleştirilmiş içerik sunmak için çerezler kullanılmaktadır.',
					'acceptAllBtn'       => 'Tümünü Kabul Et',
					'acceptNecessaryBtn' => 'Yalnızca Zorunlular',
					'showPreferencesBtn' => 'Tercihleri Yönet',
					'footer'             => self::build_footer( 'tr' ),
				),
				'preferencesModal' => array(
					'title'               => 'Gizlilik ve Çerez Tercih Merkezi',
					'acceptAllBtn'        => 'Tümünü Kabul Et',
					'acceptNecessaryBtn'  => 'Tümünü Reddet',
					'savePreferencesBtn'  => 'Tercihleri Kaydet',
					'closeIconLabel'      => 'Pencereyi Kapat',
					'serviceCounterLabel' => 'Servis|Servisler',
					'sections'            => self::build_sections( 'tr', $categories ),
				),
			),

			// 3. GERMAN (DE)
			'de' => array(
				'consentModal'     => array(
					'title'              => 'Wir schätzen Ihre Privatsphäre',
					'description'        => 'Diese Website verwendet Cookies zur Optimierung Ihrer Nutzererfahrung, zur Website-Analyse und zur Anzeige relevanter Inhalte.',
					'acceptAllBtn'       => 'Alle akzeptieren',
					'acceptNecessaryBtn' => 'Nur essenzielle akzeptieren',
					'showPreferencesBtn' => 'Einstellungen verwalten',
					'footer'             => self::build_footer( 'de' ),
				),
				'preferencesModal' => array(
					'title'               => 'Datenschutz-Präferenzzentrum',
					'acceptAllBtn'        => 'Alle akzeptieren',
					'acceptNecessaryBtn'  => 'Alle ablehnen',
					'savePreferencesBtn'  => 'Einstellungen speichern',
					'closeIconLabel'      => 'Fenster schließen',
					'serviceCounterLabel' => 'Dienst|Dienste',
					'sections'            => self::build_sections( 'de', $categories ),
				),
			),

			// 4. FRENCH (FR)
			'fr' => array(
				'consentModal'     => array(
					'title'              => 'Nous respectons votre vie privée',
					'description'        => 'Ce site utilise des cookies pour optimiser votre expérience, analyser le trafic et afficher des contenus personnalisés.',
					'acceptAllBtn'       => 'Tout accepter',
					'acceptNecessaryBtn' => 'Refuser les non essentiels',
					'showPreferencesBtn' => 'Gérer les préférences',
					'footer'             => self::build_footer( 'fr' ),
				),
				'preferencesModal' => array(
					'title'               => 'Centre de préférences de confidentialité',
					'acceptAllBtn'        => 'Tout accepter',
					'acceptNecessaryBtn'  => 'Tout refuser',
					'savePreferencesBtn'  => 'Enregistrer les choix',
					'closeIconLabel'      => 'Fermer la fenêtre',
					'serviceCounterLabel' => 'Service|Services',
					'sections'            => self::build_sections( 'fr', $categories ),
				),
			),

			// 5. SPANISH (ES)
			'es' => array(
				'consentModal'     => array(
					'title'              => 'Valoramos su privacidad',
					'description'        => 'Este sitio web utiliza cookies para optimizar su experiencia, analizar el tráfico y ofrecer contenido personalizado.',
					'acceptAllBtn'       => 'Aceptar todo',
					'acceptNecessaryBtn' => 'Rechazar no esenciales',
					'showPreferencesBtn' => 'Gestionar preferencias',
					'footer'             => self::build_footer( 'es' ),
				),
				'preferencesModal' => array(
					'title'               => 'Centro de preferencias de privacidad',
					'acceptAllBtn'        => 'Aceptar todo',
					'acceptNecessaryBtn'  => 'Rechazar todo',
					'savePreferencesBtn'  => 'Guardar preferencias',
					'closeIconLabel'      => 'Cerrar ventana',
					'serviceCounterLabel' => 'Servicio|Servicios',
					'sections'            => self::build_sections( 'es', $categories ),
				),
			),

			// 6. ITALIAN (IT)
			'it' => array(
				'consentModal'     => array(
					'title'              => 'Rispettiamo la tua privacy',
					'description'        => 'Questo sito utilizza i cookie per ottimizzare la tua esperienza, analizzare il traffico e mostrare contenuti personalizzati.',
					'acceptAllBtn'       => 'Accetta tutti',
					'acceptNecessaryBtn' => 'Rifiuta non necessari',
					'showPreferencesBtn' => 'Gestisci preferenze',
					'footer'             => self::build_footer( 'it' ),
				),
				'preferencesModal' => array(
					'title'               => 'Centro preferenze sulla privacy',
					'acceptAllBtn'        => 'Accetta tutti',
					'acceptNecessaryBtn'  => 'Rifiuta tutti',
					'savePreferencesBtn'  => 'Salva preferenze',
					'closeIconLabel'      => 'Chiudi finestra',
					'serviceCounterLabel' => 'Servizio|Servizi',
					'sections'            => self::build_sections( 'it', $categories ),
				),
			),

			// 7. DUTCH (NL)
			'nl' => array(
				'consentModal'     => array(
					'title'              => 'Wij hechten waarde aan uw privacy',
					'description'        => 'Deze website maakt gebruik van cookies om uw ervaring te optimaliseren, verkeer te analyseren en gepersonaliseerde inhoud te tonen.',
					'acceptAllBtn'       => 'Alles accepteren',
					'acceptNecessaryBtn' => 'Alleen noodzakelijk',
					'showPreferencesBtn' => 'Voorkeuren beheren',
					'footer'             => self::build_footer( 'nl' ),
				),
				'preferencesModal' => array(
					'title'               => 'Privacyvoorkeurencentrum',
					'acceptAllBtn'        => 'Alles accepteren',
					'acceptNecessaryBtn'  => 'Alles weigeren',
					'savePreferencesBtn'  => 'Voorkeuren opslaan',
					'closeIconLabel'      => 'Venster sluiten',
					'serviceCounterLabel' => 'Dienst|Diensten',
					'sections'            => self::build_sections( 'nl', $categories ),
				),
			),

			// 8. ARABIC (AR) — RTL
			'ar' => array(
				'consentModal'     => array(
					'title'              => 'نحن نقدر خصوصيتك',
					'description'        => 'يستخدم هذا الموقع ملفات تعريف الارتباط لتحسين تجربتك، وتحليل حركة المرور، وعرض محتوى مخصص يناسب اهتماماتك.',
					'acceptAllBtn'       => 'قبول الكل',
					'acceptNecessaryBtn' => 'رفض غير الضروري',
					'showPreferencesBtn' => 'إدارة التفضيلات',
					'footer'             => self::build_footer( 'ar' ),
				),
				'preferencesModal' => array(
					'title'               => 'مركز تفضيلات الخصوصية',
					'acceptAllBtn'        => 'قبول الكل',
					'acceptNecessaryBtn'  => 'رفض الكل',
					'savePreferencesBtn'  => 'حفظ التفضيلات',
					'closeIconLabel'      => 'إغلاق النافذة',
					'serviceCounterLabel' => 'خدمة|خدمات',
					'sections'            => self::build_sections( 'ar', $categories ),
				),
			),

			// 9. RUSSIAN (RU)
			'ru' => array(
				'consentModal'     => array(
					'title'              => 'Мы уважаем вашу конфиденциальность',
					'description'        => 'Этот сайт использует файлы cookie для оптимизации работы, анализа трафика и отображения персонализированного контента.',
					'acceptAllBtn'       => 'Принять все',
					'acceptNecessaryBtn' => 'Отклонить необязательные',
					'showPreferencesBtn' => 'Настроить предпочтения',
					'footer'             => self::build_footer( 'ru' ),
				),
				'preferencesModal' => array(
					'title'               => 'Центр настроек конфиденциальности',
					'acceptAllBtn'        => 'Принять все',
					'acceptNecessaryBtn'  => 'Отклонить все',
					'savePreferencesBtn'  => 'Сохранить настройки',
					'closeIconLabel'      => 'Закрыть окно',
					'serviceCounterLabel' => 'Сервис|Сервисы',
					'sections'            => self::build_sections( 'ru', $categories ),
				),
			),
		);

		/**
		 * Filter all compiled language packs.
		 *
		 * @param array<string, array<string, mixed>> $packs
		 * @param list<array<string, mixed>> $categories
		 */
		return (array) apply_filters( 'tuedion_cookie_language_packs', $packs, $categories );
	}

	/**
	 * Build localized modal sections for a specific language.
	 *
	 * @param string                     $lang       Language code.
	 * @param list<array<string, mixed>> $categories Categories to add as sections.
	 * @return list<array<string, mixed>>
	 */
	private static function build_sections( string $lang, array $categories ): array {
		$overview_map = array(
			'en' => array(
				'title'       => 'Cookie & Privacy Overview',
				'description' => 'We use cookies to ensure the basic functionalities of the website and to enhance your online experience. You can choose for each category to opt-in/out whenever you want.',
			),
			'tr' => array(
				'title'       => 'Çerez ve Gizlilik Tercihleri',
				'description' => 'Web sitemizin temel işlevlerini sağlamak ve çevrim içi deneyiminizi geliştirmek için çerezler kullanıyoruz. Tercihlerinizi dilediğiniz zaman güncelleyebilirsiniz.',
			),
			'de' => array(
				'title'       => 'Cookie- und Datenschutzübersicht',
				'description' => 'Wir verwenden Cookies, um die grundlegenden Funktionen der Website zu gewährleisten und Ihr Online-Erlebnis zu verbessern. Sie können Ihre Einstellungen jederzeit anpassen.',
			),
			'fr' => array(
				'title'       => 'Aperçu des cookies et de la confidentialité',
				'description' => 'Nous utilisons des cookies pour garantir les fonctionnalités de base du site et améliorer votre expérience. Vous pouvez modifier vos préférences à tout moment.',
			),
			'es' => array(
				'title'       => 'Resumen de cookies y privacidad',
				'description' => 'Utilizamos cookies para garantizar las funciones básicas del sitio web y mejorar su experiencia en línea. Puede cambiar sus preferencias en cualquier momento.',
			),
			'it' => array(
				'title'       => 'Panoramica su cookie e privacy',
				'description' => 'Utilizziamo i cookie per garantire le funzionalità di base del sito e migliorare la tua esperienza online. Puoi modificare le tue preferenze in qualsiasi momento.',
			),
			'nl' => array(
				'title'       => 'Overzicht van cookies en privacy',
				'description' => 'Wij gebruiken cookies om de basisfuncties van de website te garanderen en uw online ervaring te verbeteren. U kunt uw voorkeuren op elk gewenst moment wijzigen.',
			),
			'ar' => array(
				'title'       => 'نظرة عامة على ملفات تعريف الارتباط والخصوصية',
				'description' => 'نستخدم ملفات تعريف الارتباط لضمان الوظائف الأساسية للموقع وتحسين تجربتك عبر الإنترنت. يمكنك تعديل تفضيلاتك في أي وقت تشاء.',
			),
			'ru' => array(
				'title'       => 'Обзор файлов cookie и конфиденциальности',
				'description' => 'Мы используем файлы cookie для обеспечения базовой функциональности сайта и повышения удобства пользователей. Вы можете изменить настройки в любое время.',
			),
		);

		$sections = array( $overview_map[ $lang ] ?? $overview_map['en'] );

		// Standard localized translations for default category IDs.
		$labels_map = array(
			'necessary'     => array(
				'en' => 'Strictly Necessary',
				'tr' => 'Zorunlu Çerezler',
				'de' => 'Unbedingt erforderlich',
				'fr' => 'Strictement nécessaires',
				'es' => 'Estrictamente necesarias',
				'it' => 'Strettamente necessari',
				'nl' => 'Strikt noodzakelijk',
				'ar' => 'ضرورية للغاية',
				'ru' => 'Строго необходимые',
			),
			'functionality' => array(
				'en' => 'Functionality',
				'tr' => 'İşlevsel Çerezler',
				'de' => 'Funktionalität',
				'fr' => 'Fonctionnalité',
				'es' => 'Funcionalidad',
				'it' => 'Funzionalità',
				'nl' => 'Functionaliteit',
				'ar' => 'الوظائف والتفضيلات',
				'ru' => 'Функциональные',
			),
			'analytics'     => array(
				'en' => 'Analytics & Performance',
				'tr' => 'Analitik ve Performans',
				'de' => 'Analyse und Leistung',
				'fr' => 'Statistiques et performance',
				'es' => 'Analítica y rendimiento',
				'it' => 'Analitica e prestazioni',
				'nl' => 'Analyses en prestaties',
				'ar' => 'التحليلات والأداء',
				'ru' => 'Аналитика и производительность',
			),
			'marketing'     => array(
				'en' => 'Marketing & Advertising',
				'tr' => 'Pazarlama ve Reklam',
				'de' => 'Marketing und Werbung',
				'fr' => 'Marketing et publicité',
				'es' => 'Marketing y publicidad',
				'it' => 'Marketing e pubblicità',
				'nl' => 'Marketing en advertenties',
				'ar' => 'التسويق والإعلانات',
				'ru' => 'Маркетинг и реклама',
			),
		);

		$desc_map = array(
			'necessary'     => array(
				'en' => 'These cookies are essential for the proper functioning of the website and cannot be disabled.',
				'tr' => 'Web sitesinin düzgün çalışması için zorunludur ve kapatılamaz.',
				'de' => 'Diese Cookies sind für das ordnungsgemäße Funktionieren der Website unerlässlich und können nicht deaktiviert werden.',
				'fr' => 'Ces cookies sont indispensables au bon fonctionnement du site web et ne peuvent pas être désactivés.',
				'es' => 'Estas cookies son esenciales para el correcto funcionamiento del sitio web y no se pueden desactivar.',
				'it' => 'Questi cookie sono essenziali per il corretto funzionamento del sito web e non possono essere disattivati.',
				'nl' => 'Deze cookies zijn essentieel voor de goede werking van de website en kunnen niet worden uitgeschakeld.',
				'ar' => 'ملفات تعريف الارتباط هذه ضرورية لعمل الموقع بشكل سليم ولا يمكن تعطيلها.',
				'ru' => 'Эти файлы cookie необходимы для правильной работы сайта и не могут быть отключены.',
			),
			'functionality' => array(
				'en' => 'These cookies allow the website to remember choices you make (such as language or region).',
				'tr' => 'Dil ve bölge gibi tercihlerinizi hatırlamamızı sağlar.',
				'de' => 'Diese Cookies ermöglichen es der Website, von Ihnen getroffene Auswahlen (wie Sprache oder Region) zu speichern.',
				'fr' => 'Ces cookies permettent au site de mémoriser vos choix (comme la langue ou la région).',
				'es' => 'Estas cookies permiten que el sitio recuerde las opciones elegidas (como el idioma o la región).',
				'it' => 'Questi cookie consentono al sito di ricordare le scelte effettuate (come la lingua o la regione).',
				'nl' => 'Deze cookies stellen de website in staat keuzes te onthouden (zoals taal of regio).',
				'ar' => 'تتيح ملفات تعريف الارتباط هذه للموقع تذكر الخيارات التي تحددها (مثل اللغة أو المنطقة).',
				'ru' => 'Эти файлы cookie позволяют сайту запоминать сделанный вами выбор (например, язык или регион).',
			),
			'analytics'     => array(
				'en' => 'These cookies help us understand how visitors interact with our website to improve performance.',
				'tr' => 'Sitemizi nasıl kullandığınızı anlayarak performansı artırmamıza yardımcı olur.',
				'de' => 'Diese Cookies helfen uns zu verstehen, wie Besucher mit der Website interagieren, um die Leistung zu verbessern.',
				'fr' => 'Ces cookies nous aident à comprendre comment les visiteurs interagissent avec le site afin d\'en améliorer les performances.',
				'es' => 'Estas cookies nos ayudan a entender cómo interactúan los visitantes con el sitio web para mejorar el rendimiento.',
				'it' => 'Questi cookie ci aiutano a capire come i visitatori interagiscono con il sito web per migliorarne le prestazioni.',
				'nl' => 'Deze cookies helpen ons te begrijpen hoe bezoekers omgaan met de website om de prestaties te verbeteren.',
				'ar' => 'تساعدنا ملفات تعريف الارتباط هذه على فهم كيفية تفاعل الزوار مع الموقع لتحسين الأداء.',
				'ru' => 'Эти файлы cookie помогают понять, как посетители взаимодействуют с сайтом, для повышения его эффективности.',
			),
			'marketing'     => array(
				'en' => 'These cookies are used to deliver personalized advertisements relevant to your interests.',
				'tr' => 'İlgi alanlarınıza uygun kişiselleştirilmiş reklamlar sunmak için kullanılır.',
				'de' => 'Diese Cookies werden verwendet, um für Sie relevante, personalisierte Werbung bereitzustellen.',
				'fr' => 'Ces cookies sont utilisés pour diffuser des publicités personnalisées adaptées à vos centres d\'intérêt.',
				'es' => 'Estas cookies se utilizan para ofrecer publicidad personalizada relevante para sus intereses.',
				'it' => 'Questi cookie vengono utilizzati per fornire annunci pubblicitari personalizzati pertinenti ai tuoi interessi.',
				'nl' => 'Deze cookies worden gebruikt om gepersonaliseerde advertenties te leveren die relevant zijn voor uw interesses.',
				'ar' => 'تُستخدم ملفات تعريف الارتباط هذه لتقديم إعلانات مخصصة تناسب اهتماماتك.',
				'ru' => 'Эти файлы cookie используются для показа персонализированной рекламы, соответствующей вашим интересам.',
			),
		);

		if ( is_array( $categories ) ) {
			foreach ( $categories as $cat ) {
				if ( ! is_array( $cat ) || empty( $cat['id'] ) ) {
					continue;
				}
				$cat_id        = (string) $cat['id'];
				$default_label = $cat['label'] ?? $cat_id;
				$default_desc  = $cat['description'] ?? '';

				$title = $labels_map[ $cat_id ][ $lang ] ?? $default_label;
				$desc  = $desc_map[ $cat_id ][ $lang ] ?? $default_desc;

				$section = array(
					'title'          => $title,
					'description'    => $desc,
					'linkedCategory' => $cat_id,
				);

				$cookie_table = \Tuedion\CookieConsent\Consent\Cookie_Table_Builder::build( $cat_id, $lang );
				if ( null !== $cookie_table ) {
					$section['cookieTable'] = $cookie_table;
				}

				$sections[] = $section;
			}
		}

		return $sections;
	}

	/**
	 * Build localized Privacy Policy & Terms of Service HTML links for modal footers.
	 *
	 * @param string $lang Language code.
	 */
	public static function build_footer( string $lang ): string {
		$privacy_url = \Tuedion\CookieConsent\Consent\Language_Resolver::get_privacy_policy_url( $lang );
		$terms_url   = \Tuedion\CookieConsent\Consent\Language_Resolver::get_terms_url( $lang );

		$priv_label  = \Tuedion\CookieConsent\Consent\Language_Resolver::get_privacy_policy_title( $lang );
		$terms_label = \Tuedion\CookieConsent\Consent\Language_Resolver::get_terms_title( $lang );

		$links = array();
		if ( ! empty( $privacy_url ) && '#' !== $privacy_url ) {
			$links[] = '<a href="' . esc_url( $privacy_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $priv_label ) . '</a>';
		}

		if ( ! empty( $terms_url ) ) {
			$links[] = '<a href="' . esc_url( $terms_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $terms_label ) . '</a>';
		}

		return ! empty( $links ) ? implode( ' &nbsp;·&nbsp; ', $links ) : '';
	}
}
