/* global ajaxurl */
/* eslint-disable no-alert -- Admin screen: the browser alert, confirm and prompt dialogs report scan results and ask before a destructive action. */
/**
 * Tuedion Cookie - Admin Cookie Scanner Controller v3.0
 * Orchestrates multi-mode crawls (Quick, Smart, Full), iframe runtime audits,
 * progress tracking, unknown resource governance, and diff tracking.
 */
document.addEventListener('DOMContentLoaded', function () {
	'use strict';

	const config = window.tdccScannerConfig || {};
	const scanBtns = document.querySelectorAll('.tdcc-client-scan-btn');
	if (!scanBtns.length) {
		return;
	}

	const ajaxUrl =
		config.ajaxUrl ||
		(typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php');
	const nonce = config.nonce || '';
	const strings = config.strings || {
		scanningPages: 'Scanning pages...',
		analyzingResults: 'Analyzing results...',
		scanComplete: 'Scan complete! Updating preferences...',
		timeoutError: 'Scan timed out. Please try again.',
		networkError: 'Network error during scan processing.',
		genericError: 'Error occurred during scan.',
		noTargetsSelected:
			'Please select at least one page or post type to scan.',
	};

	// 1. Mode Cards Selector and Dynamic Panel Switching
	const modeCards = document.querySelectorAll('.tdcc-mode-card');
	const modePanels = document.querySelectorAll('.tdcc-mode-panel');

	function getActiveMode() {
		const activeRadio = document.querySelector(
			'input[name="active_scan_mode"]:checked'
		);
		return activeRadio ? activeRadio.value : 'quick';
	}

	function setActiveMode(mode) {
		modeCards.forEach(function (card) {
			if (card.getAttribute('data-mode') === mode) {
				card.classList.add('is-active');
				const radio = card.querySelector('input[type="radio"]');
				if (radio) {
					radio.checked = true;
				}
			} else {
				card.classList.remove('is-active');
			}
		});

		modePanels.forEach(function (panel) {
			if (panel.id === 'tdcc-panel-mode-' + mode) {
				panel.classList.add('is-active');
			} else {
				panel.classList.remove('is-active');
			}
		});
	}

	modeCards.forEach(function (card) {
		card.addEventListener('click', function () {
			const mode = this.getAttribute('data-mode');
			if (mode) {
				setActiveMode(mode);
			}
		});
	});

	// 2. Dynamic Scope Chips Checkbox Sync
	const scopeChips = document.querySelectorAll(
		'#tdcc-scanner-scope-items .tdcc-scope-chip'
	);
	scopeChips.forEach(function (chip) {
		const cb = chip.querySelector('input[type="checkbox"]');
		if (!cb) {
			return;
		}

		cb.addEventListener('change', function () {
			if (this.checked) {
				chip.classList.add('is-checked');
			} else {
				chip.classList.remove('is-checked');
			}
		});
	});

	// Progress Bar DOM Elements
	const progressContainer = document.getElementById('tdcc-scanner-progress');
	const progressBar = document.getElementById('tdcc-progress-bar');
	const progressPercent = document.getElementById('tdcc-progress-percent');
	const progressLabel = document.getElementById('tdcc-progress-label');
	const progressStep = document.getElementById('tdcc-progress-step');
	const progressUrl = document.getElementById('tdcc-progress-url');

	// 3. Scan Trigger Handler
	scanBtns.forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			const _btn = this;
			const originalText = _btn.innerHTML;

			// If button specified a mode override (e.g. drift notice "Run Smart Scan Now")
			const overrideMode = _btn.getAttribute('data-mode');
			if (overrideMode) {
				setActiveMode(overrideMode);
			}

			const currentMode = getActiveMode();
			const btnNonce = _btn.getAttribute('data-nonce') || nonce;

			_btn.innerHTML =
				'<span class="dashicons dashicons-update tdcc-spin"></span> ' +
				strings.scanningPages;
			_btn.disabled = true;

			if (progressContainer) {
				progressContainer.classList.add('is-active');
				if (progressBar) {
					progressBar.style.width = '5%';
				}
				if (progressPercent) {
					progressPercent.textContent = '5%';
				}
				if (progressLabel) {
					progressLabel.textContent =
						'Planning crawl targets for ' +
						currentMode.toUpperCase() +
						' Scan...';
				}
				if (progressStep) {
					progressStep.textContent =
						'Discovering pages, sitemaps and menus...';
				}
				if (progressUrl) {
					progressUrl.textContent = '';
				}
			}

			const scanStartTime = Math.floor(Date.now() / 1000);

			// Step 1: Request Planned URLs from Server
			const planFd = new URLSearchParams();
			planFd.append('action', 'tdcc_plan_scan_urls');
			planFd.append('nonce', btnNonce);
			planFd.append('mode', currentMode);

			if (currentMode === 'quick') {
				const stratEl = document.getElementById('tdcc-quick-strategy');
				const sizeEl = document.getElementById(
					'tdcc-quick-sample-size'
				);
				planFd.append(
					'strategy',
					stratEl ? stratEl.value : 'representative'
				);
				planFd.append('sample_size', sizeEl ? sizeEl.value : '1');

				const checkedScope = document.querySelectorAll(
					'#tdcc-scanner-scope-items input[type="checkbox"]:checked'
				);
				checkedScope.forEach(function (cb) {
					planFd.append('targets[]', cb.value);
				});
			} else if (currentMode === 'smart') {
				const sitemapEl = document.getElementById('tdcc-smart-sitemap');
				const menusEl = document.getElementById('tdcc-smart-menus');
				const criticalEl = document.getElementById(
					'tdcc-smart-critical'
				);
				const maxUrlsEl = document.getElementById(
					'tdcc-smart-max-urls'
				);
				const excludeEl = document.getElementById('tdcc-smart-exclude');
				const includeEl = document.getElementById('tdcc-smart-include');

				if (sitemapEl && sitemapEl.checked) {
					planFd.append('include_sitemap', '1');
				}
				if (menusEl && menusEl.checked) {
					planFd.append('include_menus', '1');
				}
				if (criticalEl && criticalEl.checked) {
					planFd.append('include_critical', '1');
				}
				if (maxUrlsEl) {
					planFd.append('max_urls', maxUrlsEl.value);
				}
				if (excludeEl && excludeEl.value) {
					planFd.append('exclude_rules', excludeEl.value);
				}
				if (includeEl && includeEl.value) {
					planFd.append('include_rules', includeEl.value);
				}
			}

			// Queue variables. They come before fetch(), because its callbacks use them.
			let currentUrlIndex = 0;
			const combinedData = {
				mode: currentMode,
				start_time: scanStartTime,
				cookies: [],
				scripts: [],
				iframes: [],
				storage: [],
				pixels: [],
				network: [],
				scanned_urls: [],
				discovered_urls: [],
			};
			let iframe = null;
			let timeout = null;
			let onScanMessage = null;
			const scannedUrls = [];

			fetch(ajaxUrl, {
				method: 'POST',
				headers: {
					'Content-Type':
						'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: planFd.toString(),
			})
				.then(function (res) {
					if (!res.ok) {
						throw new Error('Server returned HTTP ' + res.status);
					}
					return res.json();
				})
				.then(function (res) {
					if (
						!res.success ||
						!res.data ||
						!Array.isArray(res.data.targets) ||
						res.data.targets.length === 0
					) {
						const failMsg =
							res && res.data && res.data.message
								? res.data.message
								: 'No target pages could be planned for scanning. Please check your scope settings.';
						cleanupAndFail(failMsg);
						return;
					}

					executeCrawlQueue(res.data.targets);
				})
				.catch(function (err) {
					const errDetail =
						err && err.message ? ' (' + err.message + ')' : '';
					cleanupAndFail(strings.networkError + errDetail);
				});

			function cleanup() {
				if (timeout) {
					clearTimeout(timeout);
					timeout = null;
				}
				if (iframe) {
					iframe.remove();
					iframe = null;
				}
				if (onScanMessage) {
					window.removeEventListener('message', onScanMessage);
					onScanMessage = null;
				}
			}

			function cleanupAndFail(msg) {
				cleanup();
				_btn.innerHTML = originalText;
				_btn.disabled = false;
				if (progressContainer) {
					progressContainer.classList.remove('is-active');
				}
				if (window.tdccShowToast) {
					window.tdccShowToast('error', msg || strings.timeoutError);
				} else {
					alert(msg || strings.timeoutError);
				}
			}

			function executeCrawlQueue(targetsToScan) {
				combinedData.discovered_urls = targetsToScan.map(function (t) {
					return t.url;
				});

				function scanNextUrl() {
					if (currentUrlIndex >= targetsToScan.length) {
						finishScan();
						return;
					}

					const target = targetsToScan[currentUrlIndex];
					const stepNum = currentUrlIndex + 1;
					const totalSteps = targetsToScan.length;
					const percent = Math.min(
						92,
						Math.round((currentUrlIndex / totalSteps) * 85) + 8
					);

					_btn.innerHTML =
						'<span class="dashicons dashicons-update tdcc-spin"></span> Scanning ' +
						stepNum +
						'/' +
						totalSteps +
						'...';

					if (progressBar) {
						progressBar.style.width = percent + '%';
					}
					if (progressPercent) {
						progressPercent.textContent = percent + '%';
					}
					if (progressLabel) {
						progressLabel.textContent =
							'Scanning ' +
							stepNum +
							'/' +
							totalSteps +
							': ' +
							(target.label || target.key);
					}
					if (progressStep) {
						progressStep.textContent =
							'Auditing cookies, delayed scripts & embeds...';
					}
					if (progressUrl) {
						progressUrl.textContent = target.url.replace(
							/[?&]tdcc_audit=[^&#]*/,
							''
						);
					}

					iframe = document.createElement('iframe');
					iframe.style.display = 'none';
					// Without allow-same-origin the page cannot reach this screen or the cookies of the administrator.
					iframe.setAttribute('sandbox', 'allow-scripts');
					iframe.referrerPolicy = 'no-referrer';
					iframe.addEventListener('load', function () {
						// The client answers about 2 seconds after the load event. A page without the client
						// (redirect to a login page, frame not allowed) never answers.
						clearTimeout(timeout);
						timeout = setTimeout(closePage, 6000);
					});
					iframe.src = target.url;
					document.body.appendChild(iframe);

					// Longest time for one page.
					timeout = setTimeout(closePage, 20000);
				}

				function closePage() {
					clearTimeout(timeout);
					timeout = null;
					if (iframe) {
						iframe.remove();
						iframe = null;
					}
					currentUrlIndex++;
					scanNextUrl();
				}

				// Pages of one site share most of their scripts, so each value is kept once.
				function mergeList(list, values) {
					if (!Array.isArray(values)) {
						return;
					}
					const known = new Set(
						list.map((value) => JSON.stringify(value))
					);
					values.forEach(function (value) {
						const key = JSON.stringify(value);
						if (value && !known.has(key)) {
							known.add(key);
							list.push(value);
						}
					});
				}

				function finishScan() {
					cleanup();
					if (scannedUrls.length === 0) {
						cleanupAndFail(strings.timeoutError);
						return;
					}
					const skippedPages =
						targetsToScan.length - scannedUrls.length;
					_btn.innerHTML =
						'<span class="dashicons dashicons-update tdcc-spin"></span> ' +
						strings.analyzingResults;

					if (progressBar) {
						progressBar.style.width = '100%';
					}
					if (progressPercent) {
						progressPercent.textContent = '100%';
					}
					if (progressLabel) {
						progressLabel.textContent = strings.analyzingResults;
					}
					if (progressStep) {
						progressStep.textContent =
							'Cataloging discovered cookies and computing diff...';
					}
					if (progressUrl) {
						progressUrl.textContent = '';
					}

					combinedData.scanned_urls = scannedUrls;
					combinedData.duration = Math.max(
						1,
						Math.floor(Date.now() / 1000) - scanStartTime
					);

					const fd = new URLSearchParams();
					fd.append('action', 'tdcc_run_cookie_scan');
					fd.append('nonce', btnNonce);
					fd.append('payload', JSON.stringify(combinedData));

					fetch(ajaxUrl, {
						method: 'POST',
						headers: {
							'Content-Type':
								'application/x-www-form-urlencoded; charset=UTF-8',
						},
						body: fd.toString(),
					})
						.then(function (res) {
							if (!res.ok) {
								throw new Error(
									'Server returned HTTP ' + res.status
								);
							}
							return res.json();
						})
						.then(function (res) {
							if (res.success) {
								if (progressLabel) {
									progressLabel.textContent =
										strings.scanComplete;
								}
								if (progressStep) {
									progressStep.textContent =
										skippedPages > 0 && strings.pagesSkipped
											? strings.pagesSkipped.replace(
													'%d',
													skippedPages
												)
											: 'Updating preferences table...';
								}
								setTimeout(
									function () {
										window.location.reload();
									},
									skippedPages > 0 ? 3000 : 800
								);
							} else {
								const errMsg =
									res.data && res.data.message
										? res.data.message
										: strings.genericError;
								cleanupAndFail(errMsg);
							}
						})
						.catch(function (err) {
							const errDetail =
								err && err.message
									? ' (' + err.message + ')'
									: '';
							cleanupAndFail(strings.networkError + errDetail);
						});
				}

				onScanMessage = function (event) {
					// A frame without allow-same-origin has the origin "null".
					if (
						event.origin !== 'null' ||
						!iframe ||
						event.source !== iframe.contentWindow
					) {
						return;
					}

					if (event.data && event.data.type === 'tdcc_scan_result') {
						mergeList(combinedData.cookies, event.data.cookies);
						mergeList(combinedData.scripts, event.data.scripts);
						mergeList(combinedData.iframes, event.data.iframes);
						mergeList(combinedData.storage, event.data.storage);
						mergeList(combinedData.pixels, event.data.pixels);
						mergeList(combinedData.network, event.data.network);
						scannedUrls.push(targetsToScan[currentUrlIndex].url);
						closePage();
					}
				};

				window.addEventListener('message', onScanMessage);
				scanNextUrl();
			}
		});
	});

	// 4. Unknown Resources Management Actions
	function sendUnknownAction(subAction, resourceId, extraData, callback) {
		const fd = new URLSearchParams();
		fd.append('action', 'tdcc_manage_unknown_resource');
		fd.append('nonce', nonce);
		fd.append('sub_action', subAction);
		if (resourceId) {
			fd.append('resource_id', resourceId);
		}

		if (extraData) {
			for (const k in extraData) {
				if (extraData.hasOwnProperty(k)) {
					fd.append(k, extraData[k]);
				}
			}
		}

		fetch(ajaxUrl, {
			method: 'POST',
			headers: {
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: fd.toString(),
		})
			.then(function (res) {
				return res.json();
			})
			.then(function (res) {
				if (res.success) {
					const msg =
						res.data && res.data.message
							? res.data.message
							: 'Action completed successfully.';
					if (window.tdccShowToast) {
						window.tdccShowToast('success', msg);
					}
					if (callback) {
						callback(res);
					}
				} else {
					const err =
						res.data && res.data.message
							? res.data.message
							: 'Action failed.';
					if (window.tdccShowToast) {
						window.tdccShowToast('error', err);
					} else {
						alert(err);
					}
				}
			})
			.catch(function () {
				alert('Network error while processing resource action.');
			});
	}

	// Ignore Unknown Resource
	document
		.querySelectorAll('.tdcc-ignore-unknown-btn')
		.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				const id = this.getAttribute('data-id');
				if (!id) {
					return;
				}
				const row = document.querySelector(
					'tr[data-unknown-row="' + id + '"]'
				);
				sendUnknownAction('ignore', id, null, function () {
					if (row) {
						row.classList.add('is-ignored');
						setTimeout(function () {
							window.location.reload();
						}, 600);
					}
				});
			});
		});

	// Restore (Unignore) Unknown Resource
	document
		.querySelectorAll('.tdcc-unignore-unknown-btn')
		.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				const id = this.getAttribute('data-id');
				if (!id) {
					return;
				}
				sendUnknownAction('unignore', id, null, function () {
					setTimeout(function () {
						window.location.reload();
					}, 600);
				});
			});
		});

	// Delete Unknown Resource
	document
		.querySelectorAll('.tdcc-delete-unknown-btn')
		.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				const id = this.getAttribute('data-id');
				if (!id) {
					return;
				}
				if (
					!confirm(
						'Are you sure you want to delete this unknown resource record?'
					)
				) {
					return;
				}

				const row = document.querySelector(
					'tr[data-unknown-row="' + id + '"]'
				);
				sendUnknownAction('delete', id, null, function () {
					if (row) {
						row.remove();
					}
				});
			});
		});

	// Clear All Unknown Resources
	const clearUnknownsBtn = document.getElementById('tdcc-clear-unknowns-btn');
	if (clearUnknownsBtn) {
		clearUnknownsBtn.addEventListener('click', function (e) {
			e.preventDefault();
			if (
				!confirm(
					'Are you sure you want to clear all unknown resource records?'
				)
			) {
				return;
			}
			sendUnknownAction('clear_all', '', null, function () {
				window.location.reload();
			});
		});
	}

	// Categorize Unknown Resource as Custom Service
	document
		.querySelectorAll('.tdcc-categorize-unknown-btn')
		.forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				const id = this.getAttribute('data-id');
				const domain = this.getAttribute('data-domain') || '';
				if (!id) {
					return;
				}

				const defaultName = domain
					? domain.replace(/^www\./, '')
					: 'Custom Service';
				const serviceName = prompt(
					'Enter a friendly name for this service:',
					defaultName
				);
				if (!serviceName || !serviceName.trim()) {
					return;
				}

				let category = prompt(
					'Enter service category (marketing, analytics, functionality, necessary):',
					'marketing'
				);
				if (!category) {
					category = 'marketing';
				}
				category = category.trim().toLowerCase();

				sendUnknownAction(
					'categorize',
					id,
					{
						service_name: serviceName.trim(),
						service_category: category,
						service_domain: domain,
					},
					function () {
						setTimeout(function () {
							window.location.reload();
						}, 800);
					}
				);
			});
		});

	// 5. Open Cookie Database Definitions Updater Handler
	const updateDbBtn = document.getElementById('tdcc-update-cookie-db-btn');
	if (updateDbBtn) {
		updateDbBtn.addEventListener('click', function (e) {
			e.preventDefault();
			const _uBtn = this;
			const origHtml = _uBtn.innerHTML;
			_uBtn.innerHTML =
				'<span class="dashicons dashicons-update tdcc-spin"></span> Updating...';
			_uBtn.disabled = true;

			const uNonce = _uBtn.getAttribute('data-nonce') || nonce;
			const uFd = new URLSearchParams();
			uFd.append('action', 'tdcc_update_cookie_database');
			uFd.append('nonce', uNonce);

			fetch(ajaxUrl, {
				method: 'POST',
				headers: {
					'Content-Type':
						'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: uFd.toString(),
			})
				.then(function (res) {
					return res.json();
				})
				.then(function (res) {
					if (res.success) {
						const msg =
							res.data && res.data.message
								? res.data.message
								: 'Cookie definitions updated successfully.';
						if (window.tdccShowToast) {
							window.tdccShowToast('success', msg);
						} else {
							alert(msg);
						}
						setTimeout(function () {
							window.location.reload();
						}, 1200);
					} else {
						const err =
							res.data && res.data.message
								? res.data.message
								: 'Failed to update cookie definitions.';
						if (window.tdccShowToast) {
							window.tdccShowToast('error', err);
						} else {
							alert(err);
						}
						_uBtn.innerHTML = origHtml;
						_uBtn.disabled = false;
					}
				})
				.catch(function () {
					const netErr =
						'Network error while updating cookie definitions.';
					if (window.tdccShowToast) {
						window.tdccShowToast('error', netErr);
					} else {
						alert(netErr);
					}
					_uBtn.innerHTML = origHtml;
					_uBtn.disabled = false;
				});
		});
	}

	// 6. Reset / Clear All Scan Findings & Discovered Cookies
	function executeResetScan(btnElement) {
		const origHtml = btnElement.innerHTML;
		btnElement.innerHTML =
			'<span class="dashicons dashicons-update tdcc-spin"></span> ' +
			(strings.clearingScan || 'Clearing...');
		btnElement.disabled = true;

		const rNonce = btnElement.getAttribute('data-nonce') || nonce;
		const rFd = new URLSearchParams();
		rFd.append('action', 'tdcc_reset_scan_results');
		rFd.append('nonce', rNonce);

		fetch(ajaxUrl, {
			method: 'POST',
			headers: {
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: rFd.toString(),
		})
			.then(function (res) {
				return res.json();
			})
			.then(function (res) {
				if (res.success) {
					const msg =
						res.data && res.data.message
							? res.data.message
							: strings.resetSuccess ||
								'All scan findings cleared successfully.';
					if (window.tdccShowToast) {
						window.tdccShowToast('success', msg);
					} else {
						alert(msg);
					}
					setTimeout(function () {
						window.location.reload();
					}, 1000);
				} else {
					const err =
						res.data && res.data.message
							? res.data.message
							: strings.resetError ||
								'Failed to clear scan results.';
					if (window.tdccShowToast) {
						window.tdccShowToast('error', err);
					} else {
						alert(err);
					}
					btnElement.innerHTML = origHtml;
					btnElement.disabled = false;
				}
			})
			.catch(function () {
				const netErr =
					strings.networkError ||
					'Network error while clearing scan findings.';
				if (window.tdccShowToast) {
					window.tdccShowToast('error', netErr);
				} else {
					alert(netErr);
				}
				btnElement.innerHTML = origHtml;
				btnElement.disabled = false;
			});
	}

	const resetBtns = document.querySelectorAll(
		'#tdcc-reset-scan-btn, .tdcc-trigger-reset-scan'
	);
	resetBtns.forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			const _btn = this;
			const confirmMsg =
				strings.confirmReset ||
				'Are you sure you want to clear all discovered cookies, scanned services, and scan history?';

			if (window.Swal) {
				window.Swal.fire({
					title: 'Clear Scan Results?',
					text: confirmMsg,
					icon: 'warning',
					showCancelButton: true,
					confirmButtonColor: '#dc2626',
					cancelButtonColor: '#64748b',
					confirmButtonText: 'Yes, clear all',
					cancelButtonText: 'Cancel',
				}).then(function (result) {
					if (result.isConfirmed) {
						executeResetScan(_btn);
					}
				});
			} else if (window.confirm(confirmMsg)) {
				executeResetScan(_btn);
			}
		});
	});
});
