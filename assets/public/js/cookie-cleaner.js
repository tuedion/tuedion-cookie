/**
 * Tuedion Cookie: delete the cookies of refused services.
 *
 * CookieConsent deletes cookies too, but only for the host of the page and for
 * the path of the consent cookie. Google Analytics, for example, stores "_ga" on
 * example.com also when the page is on shop.example.com. A script can also write
 * its cookie again before the page reloads after a withdrawal. bootstrap.js
 * therefore calls erase() after each choice, and once more after the reload.
 *
 * The lists come from Cookie_Rules (PHP), the same source as the cookie table.
 */

(function () {
	'use strict';

	const scope = window.tdccConsentScope;

	/**
	 * Convert the names between slashes, such as "/^_ga/", to a RegExp.
	 *
	 * @param {Object} owner Category rules or service with a list "cookies". A page from a cache can still have plain names in it.
	 */
	function toRules(owner) {
		owner.cookies = (owner.cookies || []).map(function (item) {
			const rule = item.name ? item : { name: item };
			const match = /^\/(.+)\/$/.exec(rule.name);
			try {
				rule.name = match ? new RegExp(match[1]) : rule.name;
			} catch {
				// Not a valid expression: it stays a name and matches nothing.
			}
			return rule;
		});
	}

	/**
	 * Convert all rules of the configuration.
	 *
	 * @param {Object} categories Categories of the CookieConsent configuration.
	 */
	function prepare(categories) {
		Object.values(categories).forEach(function (category) {
			Object.values(category.services || {})
				.concat(category.autoClear || [])
				.forEach(toRules);
		});
	}

	/**
	 * Find the rule that says that the consent does not cover a cookie. The cookie
	 * of a service follows the choice for the service. Another cookie needs the
	 * whole category, like a script without a service.
	 *
	 * @param {string} name             Cookie name.
	 * @param {Object} categories       Prepared categories.
	 * @param {Object} consent          Normalized consent record.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {Object|undefined} Rule.
	 */
	function findRefused(name, categories, consent, categoryServices) {
		const find = function (owner) {
			return ((owner && owner.cookies) || []).find(function (rule) {
				return rule.name.test
					? rule.name.test(name)
					: rule.name === name;
			});
		};
		for (const id in categories) {
			const category = categories[id];
			const services = category.services || {};
			const owners = Object.keys(services).filter(function (service) {
				return find(services[service]);
			});
			const rule = find(category.autoClear) || find(services[owners[0]]);
			if (
				rule &&
				!category.readOnly &&
				!(owners.length
					? owners.some(function (service) {
							return scope.isServiceAccepted(
								consent,
								id,
								service
							);
						})
					: scope.isWholeCategoryAccepted(
							consent,
							id,
							categoryServices
						))
			) {
				return rule;
			}
		}
	}

	/**
	 * Delete the cookies that the consent does not cover. A script cannot delete
	 * a cookie with the HttpOnly attribute or a cookie of another site.
	 *
	 * @param {Object} config           CookieConsent configuration after prepare().
	 * @param {Object} consent          Normalized consent record.
	 * @param {Object} categoryServices Defined services per category.
	 */
	function erase(config, consent, categoryServices) {
		const labels = window.location.hostname.split('.');
		const secure = window.location.protocol === 'https:' ? '; secure' : '';
		document.cookie.split(/;\s*/).forEach(function (pair) {
			const name = pair.split('=')[0];
			const rule = findRefused(
				name,
				config.categories,
				consent,
				categoryServices
			);
			if (!rule) {
				return;
			}
			['/', config.cookie.path, rule.path].forEach(function (path) {
				// Without a domain, for the host, and for each parent domain.
				for (let i = -1; i < labels.length; i++) {
					document.cookie =
						name +
						'=; max-age=0; path=' +
						(path || '/') +
						(i < 0 ? '' : '; domain=' + labels.slice(i).join('.')) +
						secure;
				}
			});
		});
	}

	window.tdccCookieCleaner = Object.freeze({ prepare, erase });
})();
