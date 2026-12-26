/**
 * AxleMile Click-to-Drop Interactive Dump-Pin Map
 * Built on bundled local Leaflet 1.9.4 + OpenStreetMap standard tiles.
 * Zero external CDN JS/CSS dependencies.
 */
(function () {
	'use strict';

	function configureDefaultIcons(imagesUrl) {
		if (!window.L || !window.L.Icon || !window.L.Icon.Default || !imagesUrl) {
			return;
		}
		var base = imagesUrl.replace(/\/+$/, '') + '/';
		window.L.Icon.Default.imagePath = base;
		window.L.Icon.Default.mergeOptions({
			imagePath: base,
			iconRetinaUrl: 'marker-icon-2x.png',
			iconUrl: 'marker-icon.png',
			shadowUrl: 'marker-shadow.png'
		});
	}

	function formatCoord(val) {
		return Number(val).toFixed(5);
	}

	/**
	 * Mount a dump-pin map inside a wrapper element containing:
	 * - .axlemile-droppin-map
	 * - .axlemile-drop-lat-input
	 * - .axlemile-drop-lng-input
	 * - .axlemile-droppin-coords
	 * - .axlemile-droppin-center-btn
	 * - .axlemile-droppin-clear-btn
	 */
	function mountDropPin(wrapperEl, options) {
		if (!wrapperEl || !window.L) {
			return null;
		}
		if (wrapperEl._axlemileDropPinInstance) {
			return wrapperEl._axlemileDropPinInstance;
		}

		var cfg = window.axlemileDropPinConfig || {};
		var i18n = cfg.i18n || {};
		var opts = options || {};

		configureDefaultIcons(cfg.leafletImagesUrl || '');

		var mapEl = wrapperEl.querySelector('.axlemile-droppin-map');
		var latInput = wrapperEl.querySelector('.axlemile-drop-lat-input');
		var lngInput = wrapperEl.querySelector('.axlemile-drop-lng-input');
		var coordsEl = wrapperEl.querySelector('.axlemile-droppin-coords');
		var centerBtn = wrapperEl.querySelector('.axlemile-droppin-center-btn');
		var clearBtn = wrapperEl.querySelector('.axlemile-droppin-clear-btn');

		if (!mapEl || !latInput || !lngInput) {
			return null;
		}

		var initLat = typeof opts.initialLat === 'number' ? opts.initialLat : (typeof cfg.defaultLat === 'number' ? cfg.defaultLat : 39.8283);
		var initLng = typeof opts.initialLng === 'number' ? opts.initialLng : (typeof cfg.defaultLng === 'number' ? cfg.defaultLng : -98.5795);
		var initZoom = typeof opts.initialZoom === 'number' ? opts.initialZoom : (typeof cfg.defaultZoom === 'number' ? cfg.defaultZoom : 4);

		var map = window.L.map(mapEl, {
			center: [initLat, initLng],
			zoom: initZoom,
			scrollWheelZoom: false
		});

		var tileUrl = cfg.tileUrl || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
		window.L.tileLayer(tileUrl, {
			maxZoom: 19,
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors'
		}).addTo(map);

		var marker = null;

			function updateReadout(lat, lng) {
				if (lat === null || lng === null) {
					latInput.value = '';
					lngInput.value = '';
					if (coordsEl) {
						coordsEl.textContent = i18n.promptClick || 'Click map to place dump pin';
						coordsEl.classList.remove('has-pin');
					}
					if (clearBtn) {
						clearBtn.disabled = true;
					}
					if (typeof opts.onPinChange === 'function') {
						opts.onPinChange(null, null);
					}
					return;
				}

				var cleanLat = Number(lat).toFixed(6);
				var cleanLng = Number(lng).toFixed(6);
				latInput.value = cleanLat;
				lngInput.value = cleanLng;

				if (coordsEl) {
					coordsEl.textContent = (i18n.pinPlaced || 'Dump pin set:') + ' ' + formatCoord(lat) + ', ' + formatCoord(lng);
					coordsEl.classList.add('has-pin');
				}
				if (clearBtn) {
					clearBtn.disabled = false;
				}
				if (typeof opts.onPinChange === 'function') {
					opts.onPinChange(Number(cleanLat), Number(cleanLng));
				}
			}

		function setPin(lat, lng) {
			if (!isFinite(lat) || !isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
				return;
			}
			if (!marker) {
				marker = window.L.marker([lat, lng], {
					draggable: true,
					title: i18n.markerTooltip || 'Drag pin or click map to adjust dump spot'
				}).addTo(map);

				marker.on('dragend', function () {
					var pos = marker.getLatLng();
					updateReadout(pos.lat, pos.lng);
				});
			} else {
				marker.setLatLng([lat, lng]);
			}

			updateReadout(lat, lng);
		}

		function clearPin() {
			if (marker) {
				map.removeLayer(marker);
				marker = null;
			}
			updateReadout(null, null);
		}

		function setView(lat, lng, zoom) {
			if (!isFinite(lat) || !isFinite(lng)) {
				return;
			}
			var targetZoom = typeof zoom === 'number' ? zoom : 13;
			map.setView([lat, lng], targetZoom, { animate: true });
		}

		function centerOnZip(zipCode) {
			var cleanZip = String(zipCode || '').replace(/[^0-9]/g, '').slice(0, 5);
			if (!/^\d{5}$/.test(cleanZip)) {
				if (coordsEl && !marker) {
					coordsEl.textContent = i18n.invalidZip || 'Enter a 5-digit US delivery ZIP code first.';
				}
				return;
			}

			if (!cfg.ajaxUrl || !cfg.nonce) {
				return;
			}

			if (centerBtn) {
				centerBtn.disabled = true;
				centerBtn.textContent = i18n.centering || 'Centering...';
			}

			var fd = new FormData();
			fd.append('action', 'axlemile_zip_coords');
			fd.append('nonce', cfg.nonce);
			fd.append('zip', cleanZip);

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: fd
			})
				.then(function (resp) {
					return resp.json();
				})
				.then(function (payload) {
					if (centerBtn) {
						centerBtn.disabled = false;
						centerBtn.textContent = i18n.centerOnZip || 'Center on Delivery ZIP';
					}
					if (payload && payload.success && payload.data && isFinite(Number(payload.data.lat)) && isFinite(Number(payload.data.lng))) {
						var z = typeof payload.data.zoom === 'number' ? payload.data.zoom : 13;
						setView(Number(payload.data.lat), Number(payload.data.lng), z);
					}
				})
				.catch(function () {
					if (centerBtn) {
						centerBtn.disabled = false;
						centerBtn.textContent = i18n.centerOnZip || 'Center on Delivery ZIP';
					}
				});
		}

		map.on('click', function (ev) {
			if (ev && ev.latlng) {
				setPin(ev.latlng.lat, ev.latlng.lng);
			}
		});

		// Keyboard accessibility: Enter or Space places a dump pin at current map center.
		mapEl.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter' || ev.key === ' ') {
				ev.preventDefault();
				var center = map.getCenter();
				setPin(center.lat, center.lng);
			}
		});

		if (clearBtn) {
			clearBtn.addEventListener('click', function () {
				clearPin();
			});
		}

		if (centerBtn) {
			centerBtn.addEventListener('click', function () {
				if (typeof opts.onCenterRequest === 'function') {
					opts.onCenterRequest(instance);
					return;
				}
				var zip = typeof opts.getZip === 'function' ? opts.getZip() : '';
				centerOnZip(zip);
			});
		}

		// Restore pre-populated values if any exist.
		if (latInput.value && lngInput.value) {
			var existingLat = parseFloat(latInput.value);
			var existingLng = parseFloat(lngInput.value);
			if (isFinite(existingLat) && isFinite(existingLng)) {
				setPin(existingLat, existingLng);
				setView(existingLat, existingLng, 15);
			}
		}

		var instance = {
			map: map,
			setPin: setPin,
			clearPin: clearPin,
			setView: setView,
			centerOnZip: centerOnZip,
			invalidateSize: function () {
				window.setTimeout(function () {
					map.invalidateSize();
				}, 60);
			},
			getCoordinates: function () {
				if (!latInput.value || !lngInput.value) {
					return null;
				}
				return {
					lat: latInput.value,
					lng: lngInput.value
				};
			}
		};

		wrapperEl._axlemileDropPinInstance = instance;
		return instance;
	}

		function parseCoordsString(raw) {
			var trimmed = String(raw || '').trim();
			if (!trimmed) {
				return null;
			}
			var parts = trimmed.split(/[\s,]+/);
			if (parts.length !== 2) {
				return null;
			}
			var numPattern = /^-?(?:\d+\.?\d*|\.\d+)$/;
			if (!numPattern.test(parts[0]) || !numPattern.test(parts[1])) {
				return null;
			}
			var lat = Number(parts[0]);
			var lng = Number(parts[1]);
			if (!isFinite(lat) || !isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
				return null;
			}
			return { lat: lat, lng: lng };
		}

		function findCheckoutPostcodeInput(prefix) {
			return (
				document.getElementById(prefix + '_postcode') ||
				document.getElementById(prefix + '-postcode') ||
				document.querySelector('input[id*="' + prefix + '"][id*="postcode"]')
			);
		}

		function isCheckoutPostcodeTarget(el) {
			if (!el || el.tagName !== 'INPUT') {
				return false;
			}
			var id = String(el.id || '').toLowerCase();
			if (
				id === 'shipping-postcode' ||
				id === 'billing-postcode' ||
				id === 'shipping_postcode' ||
				id === 'billing_postcode'
			) {
				return true;
			}
			return (id.indexOf('shipping') !== -1 || id.indexOf('billing') !== -1) && id.indexOf('postcode') !== -1;
		}

		function getWooCommerceCheckoutZip() {
			var shipDiff = document.getElementById('ship-to-different-address-checkbox');
			var shipZipEl = findCheckoutPostcodeInput('shipping');
			var billZipEl = findCheckoutPostcodeInput('billing');

			if (shipDiff && shipDiff.checked && shipZipEl && shipZipEl.value) {
				return shipZipEl.value;
			}
			if (shipZipEl && shipZipEl.value && (!shipDiff || shipDiff.checked)) {
				return shipZipEl.value;
			}
			if (billZipEl && billZipEl.value) {
				return billZipEl.value;
			}
			return '';
		}

		function buildBlocksDropPinCard() {
			var cfg = window.axlemileDropPinConfig || {};
			var i18n = cfg.i18n || {};

			var card = document.createElement('div');
			card.className = 'axlemile-wc-droppin-card axlemile-wc-droppin-card--blocks';
			card.id = 'axlemile-wc-blocks-droppin-section';

			var head = document.createElement('div');
			head.className = 'axlemile-droppin-head';

			var title = document.createElement('h3');
			title.className = 'axlemile-droppin-title';
			title.textContent = i18n.blocksTitle || 'Dump Location Pin (Optional)';

			var desc = document.createElement('p');
			desc.className = 'axlemile-droppin-desc';
			desc.textContent = i18n.blocksDesc || 'Click your driveway, gravel pad, or yard spot so our dump truck driver knows exactly where to unload.';

			head.appendChild(title);
			head.appendChild(desc);

			var toolbar = document.createElement('div');
			toolbar.className = 'axlemile-droppin-toolbar';

			var centerBtn = document.createElement('button');
			centerBtn.type = 'button';
			centerBtn.className = 'axlemile-droppin-btn axlemile-droppin-center-btn';
			centerBtn.textContent = i18n.centerOnZip || 'Center on Delivery ZIP';

			var clearBtn = document.createElement('button');
			clearBtn.type = 'button';
			clearBtn.className = 'axlemile-droppin-btn axlemile-droppin-clear-btn';
			clearBtn.disabled = true;
			clearBtn.textContent = i18n.clearPin || 'Clear Pin';

			var coordsSpan = document.createElement('span');
			coordsSpan.className = 'axlemile-droppin-coords axlemile-mono';
			coordsSpan.setAttribute('aria-live', 'polite');
			coordsSpan.textContent = i18n.promptClick || 'Click map to place dump pin';

			toolbar.appendChild(centerBtn);
			toolbar.appendChild(clearBtn);
			toolbar.appendChild(coordsSpan);

			var mapDiv = document.createElement('div');
			mapDiv.id = 'axlemile-wc-blocks-droppin-map';
			mapDiv.className = 'axlemile-droppin-map';
			mapDiv.setAttribute('data-axlemile-droppin', 'checkout-blocks');
			mapDiv.setAttribute('tabindex', '0');
			mapDiv.setAttribute('role', 'application');
			mapDiv.setAttribute(
				'aria-label',
				i18n.mapAriaLabel || 'Interactive dump location map. Click to place a pin, or use arrow keys to pan and Enter to drop a pin at map center.'
			);

			var latInput = document.createElement('input');
			latInput.type = 'hidden';
			latInput.className = 'axlemile-drop-lat-input';
			latInput.value = '';

			var lngInput = document.createElement('input');
			lngInput.type = 'hidden';
			lngInput.className = 'axlemile-drop-lng-input';
			lngInput.value = '';

			card.appendChild(head);
			card.appendChild(toolbar);
			card.appendChild(mapDiv);
			card.appendChild(latInput);
			card.appendChild(lngInput);

			return card;
		}

		var blocksState = null;
		var blocksObserver = null;
		var blocksScanTimer = null;
		var blocksZipDelegationBound = false;

		function cleanupStaleBlocksCard() {
			if (blocksState && blocksState.instance && blocksState.instance.map) {
				try {
					blocksState.instance.map.remove();
				} catch (err) {
					// Ignore Leaflet teardown errors when node was already detached.
				}
			}
			if (blocksState && blocksState.card && blocksState.card.parentNode) {
				blocksState.card.parentNode.removeChild(blocksState.card);
			}
			var existingCard = document.getElementById('axlemile-wc-blocks-droppin-section');
			if (existingCard && existingCard.parentNode) {
				existingCard.parentNode.removeChild(existingCard);
			}
			blocksState = null;
		}

		function tryAutoCenterBlocksZip() {
			if (!blocksState || !blocksState.instance || !document.contains(blocksState.card)) {
				return;
			}
			if (blocksState.instance.getCoordinates()) {
				return;
			}
			var raw = String(getWooCommerceCheckoutZip() || '').replace(/[^0-9]/g, '').slice(0, 5);
			if (/^\d{5}$/.test(raw) && raw !== blocksState.lastAutoZip) {
				blocksState.lastAutoZip = raw;
				blocksState.instance.centerOnZip(raw);
			}
		}

		function bindBlocksZipDelegation() {
			if (blocksZipDelegationBound) {
				return;
			}
			blocksZipDelegationBound = true;

			function handleDelegatedZipEvent(ev) {
				if (!ev || !isCheckoutPostcodeTarget(ev.target)) {
					return;
				}
				tryAutoCenterBlocksZip();
			}

			document.addEventListener('change', handleDelegatedZipEvent, false);
			document.addEventListener('blur', handleDelegatedZipEvent, true);
		}

		function mountBlocksCheckoutField() {
			if (!window.L) {
				return false;
			}

			var coordsInput = document.querySelector('input[id*="axlemile"][id*="drop-coords"]');
			if (!coordsInput) {
				if (blocksState) {
					cleanupStaleBlocksCard();
				}
				return false;
			}

			if (
				coordsInput.getAttribute('data-axlemile-blocks-enhanced') === '1' &&
				blocksState &&
				blocksState.input === coordsInput &&
				document.contains(blocksState.card)
			) {
				return true;
			}

			cleanupStaleBlocksCard();

			var fieldWrap = coordsInput.closest ? coordsInput.closest('.wc-block-components-text-input') : null;
			var insertTarget = fieldWrap || coordsInput.parentNode;
			if (!insertTarget || !insertTarget.parentNode) {
				return false;
			}

			var card = buildBlocksDropPinCard();
			insertTarget.parentNode.insertBefore(card, insertTarget);

			var isSyncingToInput = false;
			var isSyncingFromInput = false;

			function syncToBlocksInput(lat, lng) {
				if (isSyncingFromInput) {
					return;
				}
				var nextVal = (lat !== null && lng !== null)
					? (Number(lat).toFixed(6) + ', ' + Number(lng).toFixed(6))
					: '';
				if (coordsInput.value !== nextVal) {
					var prevVal = coordsInput.value;
					var valueDesc = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value');
					var setter = valueDesc && valueDesc.set;
					isSyncingToInput = true;
					try {
						if (setter) {
							setter.call(coordsInput, nextVal);
						} else {
							coordsInput.value = nextVal;
						}
						if (coordsInput._valueTracker) {
							coordsInput._valueTracker.setValue(prevVal);
						}
						coordsInput.dispatchEvent(new Event('input', { bubbles: true }));
						coordsInput.dispatchEvent(new Event('change', { bubbles: true }));
						coordsInput.dispatchEvent(new Event('blur', { bubbles: true }));
					} finally {
						isSyncingToInput = false;
					}
				}
			}

			var instance = mountDropPin(card, {
				getZip: getWooCommerceCheckoutZip,
				onPinChange: syncToBlocksInput
			});

			if (!instance) {
				if (card.parentNode) {
					card.parentNode.removeChild(card);
				}
				return false;
			}

			coordsInput.setAttribute('data-axlemile-blocks-enhanced', '1');

			blocksState = {
				input: coordsInput,
				card: card,
				instance: instance,
				lastAutoZip: ''
			};

			function syncFromBlocksInput(recenter) {
				if (isSyncingToInput) {
					return;
				}
				var raw = String(coordsInput.value || '').trim();
				if (!raw) {
					if (instance.getCoordinates()) {
						isSyncingFromInput = true;
						try {
							instance.clearPin();
						} finally {
							isSyncingFromInput = false;
						}
					}
					return;
				}

				var parsed = parseCoordsString(raw);
				if (!parsed) {
					return;
				}

				var existing = instance.getCoordinates();
				var unchanged = existing &&
					Math.abs(parseFloat(existing.lat) - parsed.lat) < 0.000001 &&
					Math.abs(parseFloat(existing.lng) - parsed.lng) < 0.000001;
				if (!unchanged) {
					isSyncingFromInput = true;
					try {
						instance.setPin(parsed.lat, parsed.lng);
					} finally {
						isSyncingFromInput = false;
					}
					if (recenter) {
						instance.setView(parsed.lat, parsed.lng, 15);
					}
				}
			}

			coordsInput.addEventListener('blur', function () {
				syncFromBlocksInput(true);
			});
			coordsInput.addEventListener('change', function () {
				syncFromBlocksInput(true);
			});

			// Reverse-sync any pre-populated coordinate value before attempting ZIP auto-center.
			syncFromBlocksInput(true);

			// Auto-center immediately if a 5-digit US ZIP is already populated and no pin is set.
			tryAutoCenterBlocksZip();

			// Ensure Leaflet tiles render crisply inside React flex/grid layouts.
			window.setTimeout(function () {
				if (document.contains(card)) {
					instance.invalidateSize();
					tryAutoCenterBlocksZip();
				}
			}, 150);

			bindBlocksZipDelegation();
			return true;
		}

		function bootWooCommerceBlocksCheckout() {
			if (!window.L) {
				return;
			}
			// Classic Checkout already renders its own #axlemile-wc-droppin-section.
			if (document.getElementById('axlemile-wc-droppin-section')) {
				return;
			}

			mountBlocksCheckoutField();

			if (!blocksObserver && typeof window.MutationObserver === 'function' && document.body) {
				blocksObserver = new window.MutationObserver(function () {
					// Fast-exit when already mounted and connected in the live DOM.
					if (
						blocksState &&
						blocksState.input &&
						blocksState.card &&
						document.contains(blocksState.input) &&
						document.contains(blocksState.card)
					) {
						return;
					}
					if (blocksScanTimer) {
						return;
					}
					blocksScanTimer = window.setTimeout(function () {
						blocksScanTimer = null;
						mountBlocksCheckoutField();
					}, 100);
				});

				blocksObserver.observe(document.body, {
					childList: true,
					subtree: true
				});
			}
		}

		function bootWooCommerceCheckout() {
			var section = document.getElementById('axlemile-wc-droppin-section');
			if (!section || !window.L) {
				return;
			}

			var instance = mountDropPin(section, {
				getZip: getWooCommerceCheckoutZip
			});

			if (!instance) {
				return;
			}

			var initialZip = getWooCommerceCheckoutZip();
			if (/^\d{5}/.test(String(initialZip || '').trim())) {
				instance.centerOnZip(initialZip);
			}

			var lastAutoZip = '';
			function handleZipChange() {
				var raw = String(getWooCommerceCheckoutZip() || '').replace(/[^0-9]/g, '').slice(0, 5);
				if (/^\d{5}$/.test(raw) && raw !== lastAutoZip && !instance.getCoordinates()) {
					lastAutoZip = raw;
					instance.centerOnZip(raw);
				}
			}

			var shipZip = document.getElementById('shipping_postcode');
			var billZip = document.getElementById('billing_postcode');
			if (shipZip) {
				shipZip.addEventListener('blur', handleZipChange);
				shipZip.addEventListener('change', handleZipChange);
			}
			if (billZip) {
				billZip.addEventListener('blur', handleZipChange);
				billZip.addEventListener('change', handleZipChange);
			}
		}

		window.AxleMileDropPin = {
			mount: mountDropPin,
			bootBlocksCheckout: bootWooCommerceBlocksCheckout,
			getCheckoutZip: getWooCommerceCheckoutZip,
			parseCoords: parseCoordsString
		};

		function bootAll() {
			bootWooCommerceCheckout();
			bootWooCommerceBlocksCheckout();
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', bootAll);
		} else {
			bootAll();
		}
})();
