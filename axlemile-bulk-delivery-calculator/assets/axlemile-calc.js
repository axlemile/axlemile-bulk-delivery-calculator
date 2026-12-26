/**
 * AxleMile Bulk Delivery Calculator - Frontend Engine & Interactive UI
 * Plain readable vanilla JavaScript with zero external dependencies.
 */
(function () {
	'use strict';

	var CUBIC_YARDS_PER_CORD = 128 / 27;
	var FLOAT_EPSILON = 1e-9;

	function round2(value) {
		return Math.round((Number(value) + Number.EPSILON) * 100) / 100;
	}

	function round1(value) {
		return Math.round((Number(value) + Number.EPSILON) * 10) / 10;
	}

	function formatMoney(value) {
		var num = round2(value).toFixed(2);
		var parts = num.split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
		return '$' + parts.join('.');
	}

	function formatCleanNumber(value) {
		var fixed = round2(value).toFixed(2);
		return fixed.replace(/\.00$/, '').replace(/(\.\d)0$/, '$1');
	}

	function ceilSafe(numerator, denominator) {
		if (denominator <= 0) {
			return 1;
		}
		var ratio = numerator / denominator;
		var nearest = Math.round(ratio);
		if (Math.abs(ratio - nearest) < FLOAT_EPSILON) {
			return Math.max(1, nearest);
		}
		return Math.max(1, Math.ceil(ratio));
	}

	function convertQuantity(material, quantity, inputUnit) {
		var density = Math.max(100, Number(material.lbs_per_cu_yd) || 2700);
		var priceUnit = material.price_unit || 'ton';
		var qty = Math.max(0, Number(quantity) || 0);
		var weightTons = 0;
		var cubicYards = 0;
		var cords = 0;
		var unitUsed = 'ton';

		if (priceUnit === 'cord') {
			cords = qty;
			weightTons = (cords * density) / 2000;
			cubicYards = cords * CUBIC_YARDS_PER_CORD;
			unitUsed = 'cord';
		} else if (inputUnit === 'cu_yd') {
			cubicYards = qty;
			weightTons = (cubicYards * density) / 2000;
			unitUsed = 'cu_yd';
		} else {
			weightTons = qty;
			cubicYards = (weightTons * 2000) / density;
			unitUsed = 'ton';
		}

		return {
			quantity: qty,
			input_unit: unitUsed,
			weight_tons: weightTons,
			cubic_yards: cubicYards,
			cords: cords
		};
	}

	function calculateCoverage(lengthFt, widthFt, depthIn, lbsPerCuYd) {
		var length = Math.max(0, Number(lengthFt) || 0);
		var width = Math.max(0, Number(widthFt) || 0);
		var depth = Math.max(0, Number(depthIn) || 0);
		var density = Math.max(100, Number(lbsPerCuYd) || 2700);
		var cubicFeet = length * width * (depth / 12);
		var cubicYards = cubicFeet / 27;
		var weightTons = (cubicYards * density) / 2000;

		return {
			cubic_feet: round2(cubicFeet),
			cubic_yards: round2(cubicYards),
			weight_tons: round2(weightTons)
		};
	}

	function calculateQuote(materials, fleet, materialId, quantity, inputUnit, distanceMiles, preferredTruckId) {
		var material = null;
		var i;
		for (i = 0; i < materials.length; i++) {
			if (String(materials[i].id).toLowerCase() === String(materialId).toLowerCase()) {
				material = materials[i];
				break;
			}
		}
		if (!material) {
			return { ok: false, error_code: 'invalid_material', message: 'Selected material SKU was not found.' };
		}

		var qty = Number(quantity);
		if (!isFinite(qty) || qty <= 0) {
			return { ok: false, error_code: 'invalid_quantity', message: 'Please enter a quantity greater than zero.' };
		}

		var miles = Number(distanceMiles);
		if (!isFinite(miles) || miles < 0) {
			return { ok: false, error_code: 'invalid_distance', message: 'Delivery distance must be zero or greater.' };
		}

		if (!fleet || !fleet.length) {
			return { ok: false, error_code: 'empty_fleet', message: 'No dump trucks are configured for this yard.' };
		}

		var load = convertQuantity(material, qty, inputUnit);
		var unitPrice = Math.max(0, Number(material.unit_price) || 0);
		var hasMaterialPrice = unitPrice > 0;
		var materialCost = 0;

		if (hasMaterialPrice) {
			if (material.price_unit === 'cord') {
				materialCost = round2(load.cords * unitPrice);
			} else if (material.price_unit === 'cu_yd') {
				materialCost = round2(load.cubic_yards * unitPrice);
			} else {
				materialCost = round2(load.weight_tons * unitPrice);
			}
		}

		var eligible = [];
		var ineligible = [];
		var maxFleetRadius = 0;

		for (i = 0; i < fleet.length; i++) {
			var truck = fleet[i];
			var maxTons = Math.max(0.5, Number(truck.max_tons) || 8);
			var maxYards = Math.max(0.5, Number(truck.max_yards) || 6);
			var baseFee = Math.max(0, Number(truck.base_fee) || 0);
			var perMile = Math.max(0, Number(truck.per_mile) || 0);
			var freeMiles = Math.max(0, Number(truck.free_miles) || 0);
			var maxRadius = Math.max(1, Number(truck.max_radius) || 50);

			if (maxRadius > maxFleetRadius) {
				maxFleetRadius = maxRadius;
			}

			if (miles > maxRadius) {
				ineligible.push({
					truck_id: String(truck.id),
					truck_name: String(truck.name),
					max_tons: maxTons,
					max_yards: maxYards,
					base_fee: baseFee,
					per_mile: perMile,
					free_miles: freeMiles,
					max_radius: maxRadius,
					eligible: false,
					ineligible_reason: 'Outside ' + formatCleanNumber(maxRadius) + ' mi radius'
				});
				continue;
			}

			var tripsByWeight = ceilSafe(load.weight_tons, maxTons);
			var tripsByVolume = ceilSafe(load.cubic_yards, maxYards);
			var trips = Math.max(tripsByWeight, tripsByVolume);
			var bindingLimit = 'both';

			if (tripsByWeight > tripsByVolume) {
				bindingLimit = 'weight';
			} else if (tripsByVolume > tripsByWeight) {
				bindingLimit = 'volume';
			} else {
				var weightRatio = load.weight_tons / (trips * maxTons);
				var volumeRatio = load.cubic_yards / (trips * maxYards);
				if (weightRatio > volumeRatio + 1e-6) {
					bindingLimit = 'weight';
				} else if (volumeRatio > weightRatio + 1e-6) {
					bindingLimit = 'volume';
				}
			}

			var billableMiles = Math.max(0, miles - freeMiles);
			var rawTripCost = baseFee + billableMiles * perMile;
			var costPerTrip = round2(rawTripCost);
			var deliveryCost = round2(trips * rawTripCost);
			var totalCost = round2(materialCost + deliveryCost);

			eligible.push({
				truck_id: String(truck.id),
				truck_name: String(truck.name),
				max_tons: maxTons,
				max_yards: maxYards,
				base_fee: baseFee,
				per_mile: perMile,
				free_miles: freeMiles,
				max_radius: maxRadius,
				eligible: true,
				trips: trips,
				trips_by_weight: tripsByWeight,
				trips_by_volume: tripsByVolume,
				binding_limit: bindingLimit,
				billable_miles: round2(billableMiles),
				cost_per_trip: costPerTrip,
				delivery_cost: deliveryCost,
				total_cost: totalCost
			});
		}

		if (!eligible.length) {
			return {
				ok: false,
				error_code: 'out_of_radius',
				message: 'Delivery distance (' + formatCleanNumber(round1(miles)) + ' mi) exceeds our maximum service radius of ' + formatCleanNumber(maxFleetRadius) + ' miles.',
				distance_miles: round1(miles),
				max_fleet_radius: maxFleetRadius,
				fleet_options: ineligible
			};
		}

		eligible.sort(function (a, b) {
			if (Math.abs(a.delivery_cost - b.delivery_cost) > 0.0001) {
				return a.delivery_cost - b.delivery_cost;
			}
			if (a.trips !== b.trips) {
				return a.trips - b.trips;
			}
			if (Math.abs(a.max_tons - b.max_tons) > 0.0001) {
				return a.max_tons - b.max_tons;
			}
			return 0;
		});

		var recommended = eligible[0];
		var selected = recommended;
		if (preferredTruckId) {
			var prefLower = String(preferredTruckId).toLowerCase();
			for (i = 0; i < eligible.length; i++) {
				if (eligible[i].truck_id.toLowerCase() === prefLower) {
					selected = eligible[i];
					break;
				}
			}
		}

		var savingsVsNext = eligible.length > 1 ? round2(eligible[1].delivery_cost - recommended.delivery_cost) : 0;

		return {
			ok: true,
			material: material,
			load: {
				quantity: round2(load.quantity),
				input_unit: load.input_unit,
				weight_tons: round2(load.weight_tons),
				cubic_yards: round2(load.cubic_yards),
				cords: round2(load.cords)
			},
			distance_miles: round1(miles),
			material_cost: materialCost,
			has_material_price: hasMaterialPrice,
			recommended: recommended,
			selected: selected,
			savings_vs_next: savingsVsNext,
			fleet_options: eligible.concat(ineligible)
		};
	}

	// Expose pure engine for automated cross-verification against PHP.
	if (typeof window !== 'undefined') {
		window.AxleMileCalcEngine = {
			CUBIC_YARDS_PER_CORD: CUBIC_YARDS_PER_CORD,
			ceilSafe: ceilSafe,
			convertQuantity: convertQuantity,
			calculateCoverage: calculateCoverage,
			calculateQuote: calculateQuote
		};
	}

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = {
			CUBIC_YARDS_PER_CORD: CUBIC_YARDS_PER_CORD,
			ceilSafe: ceilSafe,
			convertQuantity: convertQuantity,
			calculateCoverage: calculateCoverage,
			calculateQuote: calculateQuote
		};
		return;
	}

	function initCalculator(root) {
		var rawConfig = root.getAttribute('data-config');
		if (!rawConfig) {
			return;
		}
		var config;
		try {
			config = JSON.parse(rawConfig);
		} catch (e) {
			return;
		}

		var i18n = config.i18n || {};
		var distanceCache = {};
		var state = {
			materialId: config.initialMaterialId || (config.materials[0] ? config.materials[0].id : ''),
			unit: 'ton',
			distanceZip: '',
			distanceMiles: null,
			durationMinutes: null,
			destinationLat: null,
			destinationLng: null,
			coordsApproximate: true,
			selectedTruckId: '',
			lastQuote: null
		};
		var dropPinInstance = null;

		function getMaterial() {
			for (var i = 0; i < config.materials.length; i++) {
				if (config.materials[i].id === state.materialId) {
					return config.materials[i];
				}
			}
			return config.materials[0];
		}

		var initialMat = getMaterial();
		if (initialMat) {
			state.unit = initialMat.price_unit || 'ton';
		}

		var bodyEl = root.querySelector('.axlemile-calc-body');
		var matCards = root.querySelectorAll('.axlemile-mat-card');
		var qtyInput = root.querySelector('.axlemile-qty-input');
		var unitToggle = root.querySelector('.axlemile-unit-toggle');
		var unitBtns = root.querySelectorAll('.axlemile-unit-btn');
		var cordPill = root.querySelector('.axlemile-cord-pill');
		var qtyEquiv = root.querySelector('.axlemile-qty-equiv');
		var zipInput = root.querySelector('.axlemile-zip-input');
		var calcBtn = root.querySelector('.axlemile-calc-btn');
		var errorBox = root.querySelector('.axlemile-error-box');

		var covWrap = root.querySelector('.axlemile-coverage-wrap');
		var covToggle = root.querySelector('.axlemile-coverage-toggle');
		var covPanel = root.querySelector('.axlemile-coverage-panel');
		var covLen = root.querySelector('.axlemile-cov-len');
		var covWid = root.querySelector('.axlemile-cov-wid');
		var covDep = root.querySelector('.axlemile-cov-dep');
		var covResult = root.querySelector('.axlemile-cov-result');
		var covApply = root.querySelector('.axlemile-cov-apply');

		var resultPanel = root.querySelector('.axlemile-result-panel');
		var ticketTruckName = root.querySelector('.axlemile-ticket-truck-name');
		var ticketRoute = root.querySelector('.axlemile-ticket-route');
		var tripBadge = root.querySelector('.axlemile-trip-badge');
		var splitBanner = root.querySelector('.axlemile-split-banner');
		var valLoad = root.querySelector('.axlemile-val-load');
		var labelMaterial = root.querySelector('.axlemile-label-material');
		var valMaterial = root.querySelector('.axlemile-val-material');
		var labelDelivery = root.querySelector('.axlemile-label-delivery');
		var valDelivery = root.querySelector('.axlemile-val-delivery');
		var labelTotal = root.querySelector('.axlemile-label-total');
		var valTotal = root.querySelector('.axlemile-val-total');

		var compareToggle = root.querySelector('.axlemile-compare-toggle');
		var compareBody = root.querySelector('.axlemile-compare-body');
		var fleetTbody = root.querySelector('.axlemile-fleet-tbody');

		var quoteForm = root.querySelector('.axlemile-quote-form');
		var formError = root.querySelector('.axlemile-form-error');
		var submitBtn = root.querySelector('.axlemile-submit-btn');

		var dropPinWrap = root.querySelector('.axlemile-calc-droppin-wrap');
		var dropPinToggle = root.querySelector('.axlemile-droppin-toggle');
		var dropPinPanel = root.querySelector('.axlemile-calc-droppin-panel');
		var dropLatInput = root.querySelector('.axlemile-drop-lat-input');
		var dropLngInput = root.querySelector('.axlemile-drop-lng-input');

		var confirmPanel = root.querySelector('.axlemile-confirm-panel');
		var confirmTicket = root.querySelector('.axlemile-confirm-ticket');
		var confirmCopy = root.querySelector('.axlemile-confirm-copy');
		var confirmSummary = root.querySelector('.axlemile-confirm-summary');
		var resetBtn = root.querySelector('.axlemile-reset-btn');

		function showError(msg) {
			if (!msg) {
				errorBox.hidden = true;
				errorBox.textContent = '';
				return;
			}
			errorBox.textContent = msg;
			errorBox.hidden = false;
		}

		function showFormError(msg) {
			if (!msg) {
				formError.hidden = true;
				formError.textContent = '';
				return;
			}
			formError.textContent = msg;
			formError.hidden = false;
		}

		function updateEquivalentDisplay() {
			var mat = getMaterial();
			if (!mat) {
				qtyEquiv.textContent = '';
				return;
			}
			var qty = parseFloat(qtyInput.value);
			if (!isFinite(qty) || qty <= 0) {
				qtyEquiv.textContent = '';
				return;
			}
			var conv = convertQuantity(mat, qty, state.unit);
			if (mat.price_unit === 'cord') {
				qtyEquiv.textContent = '= ' + round2(conv.weight_tons).toFixed(2) + ' tons / ' + round2(conv.cubic_yards).toFixed(2) + ' cu yd';
			} else if (state.unit === 'ton') {
				qtyEquiv.textContent = '= ' + round2(conv.cubic_yards).toFixed(2) + ' cu yd (' + formatCleanNumber(mat.lbs_per_cu_yd) + ' lb/cu yd)';
			} else {
				qtyEquiv.textContent = '= ' + round2(conv.weight_tons).toFixed(2) + ' tons (' + formatCleanNumber(mat.lbs_per_cu_yd) + ' lb/cu yd)';
			}
		}

		function updateCoveragePreview() {
			var mat = getMaterial();
			if (!mat || !mat.supports_coverage || mat.price_unit === 'cord') {
				covResult.textContent = '';
				covApply.disabled = true;
				return;
			}
			var l = parseFloat(covLen.value);
			var w = parseFloat(covWid.value);
			var d = parseFloat(covDep.value);
			if (!isFinite(l) || !isFinite(w) || !isFinite(d) || l <= 0 || w <= 0 || d <= 0) {
				covResult.textContent = '';
				covApply.disabled = true;
				return;
			}
			var cov = calculateCoverage(l, w, d, mat.lbs_per_cu_yd);
			covResult.textContent = cov.cubic_yards.toFixed(2) + ' cu yd (' + cov.weight_tons.toFixed(2) + ' tons)';
			covApply.disabled = false;
		}

		function syncUnitControls(mat) {
			var isCord = mat.price_unit === 'cord';
			unitToggle.hidden = isCord;
			cordPill.hidden = !isCord;

			if (!isCord) {
				for (var i = 0; i < unitBtns.length; i++) {
					var btnUnit = unitBtns[i].getAttribute('data-unit');
					unitBtns[i].classList.toggle('is-active', btnUnit === state.unit);
				}
			}

			var showCov = !isCord && Boolean(mat.supports_coverage);
			covWrap.hidden = !showCov;
			if (!showCov) {
				covPanel.hidden = true;
				covToggle.setAttribute('aria-expanded', 'false');
			}
			updateEquivalentDisplay();
			updateCoveragePreview();
		}

		function renderFleetTable(quote) {
			while (fleetTbody.firstChild) {
				fleetTbody.removeChild(fleetTbody.firstChild);
			}

			var options = quote.fleet_options || [];
			for (var i = 0; i < options.length; i++) {
				var opt = options[i];
				var tr = document.createElement('tr');
				var isSelected = opt.eligible && opt.truck_id === quote.selected.truck_id;
				var isRecommended = opt.eligible && opt.truck_id === quote.recommended.truck_id;

				if (isSelected) {
					tr.className = 'is-selected-row';
				} else if (!opt.eligible) {
					tr.className = 'is-ineligible-row';
				}

				var tdName = document.createElement('td');
				var strongName = document.createElement('strong');
				strongName.textContent = opt.truck_name;
				tdName.appendChild(strongName);
				if (isRecommended) {
					var space = document.createTextNode(' ');
					var pill = document.createElement('span');
					pill.className = 'axlemile-mini-pill';
					pill.textContent = i18n.recommendedBadge || 'Best Rate';
					tdName.appendChild(space);
					tdName.appendChild(pill);
				}
				tr.appendChild(tdName);

				var tdCap = document.createElement('td');
				tdCap.className = 'axlemile-mono';
				tdCap.textContent = formatCleanNumber(opt.max_tons) + 't / ' + formatCleanNumber(opt.max_yards) + ' yd';
				tr.appendChild(tdCap);

				var tdTrips = document.createElement('td');
				tdTrips.className = 'axlemile-mono';
				if (opt.eligible) {
					var limitText = opt.binding_limit === 'weight'
						? (i18n.weightLimit || 'Weight limit')
						: (opt.binding_limit === 'volume' ? (i18n.volumeLimit || 'Volume limit') : (i18n.bothLimits || 'Weight & volume'));
					tdTrips.textContent = opt.trips + ' (' + limitText + ')';
				} else {
					tdTrips.textContent = 'N/A';
				}
				tr.appendChild(tdTrips);

				var tdPrice = document.createElement('td');
				tdPrice.className = 'axlemile-mono';
				tdPrice.textContent = opt.eligible ? formatMoney(opt.delivery_cost) : opt.ineligible_reason;
				tr.appendChild(tdPrice);

				var tdAct = document.createElement('td');
				if (opt.eligible) {
					if (isSelected) {
						var selSpan = document.createElement('span');
						selSpan.className = 'axlemile-mono';
						selSpan.textContent = i18n.selectedBadge || 'Selected';
						tdAct.appendChild(selSpan);
					} else {
						var btn = document.createElement('button');
						btn.type = 'button';
						btn.className = 'axlemile-mini-btn';
						btn.textContent = i18n.selectTruck || 'Use Truck';
						btn.setAttribute('data-truck-id', opt.truck_id);
						tdAct.appendChild(btn);
					}
				}
				tr.appendChild(tdAct);

				fleetTbody.appendChild(tr);
			}
		}

		function renderQuote() {
			if (state.distanceMiles === null || !state.distanceZip) {
				return;
			}
			var qty = parseFloat(qtyInput.value);
			if (!isFinite(qty) || qty <= 0) {
				resultPanel.hidden = true;
				showError(i18n.enterValidQty || 'Enter a material quantity greater than zero.');
				return;
			}

			var quote = calculateQuote(
				config.materials,
				config.fleet,
				state.materialId,
				qty,
				state.unit,
				state.distanceMiles,
				state.selectedTruckId
			);

			if (!quote.ok) {
				state.lastQuote = null;
				resultPanel.hidden = true;
				showError(quote.message);
				return;
			}

			showError('');
			state.lastQuote = quote;
			var sel = quote.selected;

			ticketTruckName.textContent = sel.truck_name + ' (' + formatCleanNumber(sel.max_tons) + 't / ' + formatCleanNumber(sel.max_yards) + ' cu yd)';
			var routeStr = quote.distance_miles.toFixed(1) + ' road mi from ZIP ' + config.originZip + ' to ' + state.distanceZip;
			if (state.durationMinutes !== null && state.durationMinutes > 0) {
				routeStr += ' (~' + state.durationMinutes + ' min)';
			}
			ticketRoute.textContent = routeStr;

			if (sel.trips === 1) {
				tripBadge.textContent = i18n.singleTrip || '1 trip';
				tripBadge.classList.remove('is-split');
				splitBanner.hidden = true;
				splitBanner.textContent = '';
			} else {
				tripBadge.textContent = sel.trips + ' ' + (i18n.tripsSuffix || 'trips');
				tripBadge.classList.add('is-split');
				if (sel.binding_limit === 'weight') {
					splitBanner.textContent = i18n.multiTripWeight || 'Load exceeds single-truck weight capacity and splits into multiple trips.';
				} else if (sel.binding_limit === 'volume') {
					splitBanner.textContent = i18n.multiTripVolume || 'Load exceeds single-truck bed volume and splits into multiple trips.';
				} else {
					splitBanner.textContent = i18n.multiTripBoth || 'Load exceeds single-truck capacity and splits into multiple trips.';
				}
				splitBanner.hidden = false;
			}

			var unitWord = quote.load.input_unit === 'cord' ? 'cords' : (quote.load.input_unit === 'cu_yd' ? 'cu yd' : 'tons');
			if (quote.load.input_unit === 'cord') {
				valLoad.textContent = formatCleanNumber(quote.load.quantity) + ' cords (' + quote.load.weight_tons.toFixed(2) + ' tons / ' + quote.load.cubic_yards.toFixed(2) + ' cu yd)';
			} else if (quote.load.input_unit === 'cu_yd') {
				valLoad.textContent = formatCleanNumber(quote.load.quantity) + ' ' + unitWord + ' (' + quote.load.weight_tons.toFixed(2) + ' tons)';
			} else {
				valLoad.textContent = formatCleanNumber(quote.load.quantity) + ' ' + unitWord + ' (' + quote.load.cubic_yards.toFixed(2) + ' cu yd)';
			}

			if (quote.has_material_price) {
				var pUnit = quote.material.price_unit === 'cord' ? 'cord' : (quote.material.price_unit === 'cu_yd' ? 'cu yd' : 'ton');
				labelMaterial.textContent = quote.material.name + ' (' + formatMoney(quote.material.unit_price) + '/' + pUnit + ')';
				valMaterial.textContent = formatMoney(quote.material_cost);
				valMaterial.classList.remove('axlemile-delivery-only-tag');
			} else {
				labelMaterial.textContent = quote.material.name;
				valMaterial.textContent = i18n.deliveryOnlyNote || 'Delivery quote only (material priced separately)';
				valMaterial.classList.add('axlemile-delivery-only-tag');
			}

			var rateDesc = sel.trips + (sel.trips === 1 ? ' trip' : ' trips') + ' x (' + formatMoney(sel.base_fee) + ' base';
			if (sel.billable_miles > 0 && sel.per_mile > 0) {
				rateDesc += ' + ' + formatCleanNumber(sel.billable_miles) + ' mi x ' + formatMoney(sel.per_mile);
			} else if (sel.free_miles > 0) {
				rateDesc += ', within ' + formatCleanNumber(sel.free_miles) + ' free mi';
			}
			rateDesc += ')';

			labelDelivery.textContent = 'Delivery: ' + rateDesc;
			valDelivery.textContent = formatMoney(sel.delivery_cost);

			if (quote.has_material_price) {
				labelTotal.textContent = 'Estimated Total';
				valTotal.textContent = formatMoney(sel.total_cost);
			} else {
				labelTotal.textContent = 'Estimated Delivery Total';
				valTotal.textContent = formatMoney(sel.delivery_cost);
			}

			renderFleetTable(quote);
			resultPanel.hidden = false;
		}

		function requestDistanceAndCalculate() {
			showError('');
			showFormError('');

			var destZip = String(zipInput.value || '').replace(/[^0-9]/g, '');
			zipInput.value = destZip;

			if (!/^\d{5}$/.test(destZip)) {
				showError(i18n.enterValidZip || 'Enter a valid 5-digit US delivery ZIP code.');
				zipInput.focus();
				return;
			}

			var qty = parseFloat(qtyInput.value);
			if (!isFinite(qty) || qty <= 0) {
				showError(i18n.enterValidQty || 'Enter a material quantity greater than zero.');
				qtyInput.focus();
				return;
			}

			if (distanceCache[destZip]) {
				state.distanceZip = destZip;
				state.distanceMiles = distanceCache[destZip].distanceMiles;
				state.durationMinutes = distanceCache[destZip].durationMinutes;
				state.destinationLat = distanceCache[destZip].destinationLat;
				state.destinationLng = distanceCache[destZip].destinationLng;
				state.coordsApproximate = distanceCache[destZip].coordsApproximate;
				state.selectedTruckId = '';
				if (dropPinInstance && state.destinationLat !== null && state.destinationLng !== null && !dropPinInstance.getCoordinates()) {
					dropPinInstance.setView(state.destinationLat, state.destinationLng, state.coordsApproximate ? 10 : 14);
				}
				renderQuote();
				return;
			}

			calcBtn.disabled = true;
			calcBtn.textContent = i18n.calculating || 'Calculating road miles...';

			var formData = new FormData();
			formData.append('action', 'axlemile_distance');
			formData.append('nonce', config.nonce);
			formData.append('destination_zip', destZip);
			if (config.originZip && config.originSig) {
				formData.append('origin_zip', config.originZip);
				formData.append('origin_sig', config.originSig);
			}

			fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			})
				.then(function (resp) {
					return resp.json();
				})
				.then(function (payload) {
					calcBtn.disabled = false;
					calcBtn.textContent = i18n.calculateBtn || 'Calculate Delivery';

					if (!payload || !payload.success || !payload.data) {
						var errMsg = (payload && payload.data && payload.data.message) ? payload.data.message : (i18n.distanceFailed || 'Unable to look up driving distance.');
						resultPanel.hidden = true;
						showError(errMsg);
						return;
					}

					var distVal = Number(payload.data.distanceMiles);
					var durVal = payload.data.durationMinutes !== null && payload.data.durationMinutes !== undefined
						? Number(payload.data.durationMinutes)
						: null;
					var destLat = payload.data.destinationLat !== null && payload.data.destinationLat !== undefined && isFinite(Number(payload.data.destinationLat))
						? Number(payload.data.destinationLat)
						: null;
					var destLng = payload.data.destinationLng !== null && payload.data.destinationLng !== undefined && isFinite(Number(payload.data.destinationLng))
						? Number(payload.data.destinationLng)
						: null;
					var isApprox = Boolean(payload.data.coordsApproximate);

					distanceCache[destZip] = {
						distanceMiles: distVal,
						durationMinutes: durVal,
						destinationLat: destLat,
						destinationLng: destLng,
						coordsApproximate: isApprox
					};

					state.distanceZip = destZip;
					state.distanceMiles = distVal;
					state.durationMinutes = durVal;
					state.destinationLat = destLat;
					state.destinationLng = destLng;
					state.coordsApproximate = isApprox;
					state.selectedTruckId = '';
					if (dropPinInstance && destLat !== null && destLng !== null && !dropPinInstance.getCoordinates()) {
						dropPinInstance.setView(destLat, destLng, isApprox ? 10 : 14);
					}
					renderQuote();
				})
				.catch(function () {
					calcBtn.disabled = false;
					calcBtn.textContent = i18n.calculateBtn || 'Calculate Delivery';
					resultPanel.hidden = true;
					showError(i18n.distanceFailed || 'Unable to look up driving distance right now.');
				});
		}

		// Material card selection
		for (var m = 0; m < matCards.length; m++) {
			matCards[m].addEventListener('click', function () {
				var matId = this.getAttribute('data-material-id');
				if (!matId) {
					return;
				}
				var prevMat = getMaterial();
				state.materialId = matId;
				var nextMat = getMaterial();

				for (var j = 0; j < matCards.length; j++) {
					var active = matCards[j].getAttribute('data-material-id') === matId;
					matCards[j].classList.toggle('is-selected', active);
					matCards[j].setAttribute('aria-checked', active ? 'true' : 'false');
				}

				state.unit = nextMat.price_unit || 'ton';
				if (prevMat && prevMat.price_unit !== 'cord' && nextMat.price_unit === 'cord') {
					qtyInput.value = '2';
				} else if (prevMat && prevMat.price_unit === 'cord' && nextMat.price_unit !== 'cord') {
					qtyInput.value = '10';
				}
				state.selectedTruckId = '';
				syncUnitControls(nextMat);
				renderQuote();
			});
		}

		// Unit toggle (Tons <-> Cu Yd)
		for (var u = 0; u < unitBtns.length; u++) {
			unitBtns[u].addEventListener('click', function () {
				var targetUnit = this.getAttribute('data-unit');
				var mat = getMaterial();
				if (!mat || mat.price_unit === 'cord' || targetUnit === state.unit) {
					return;
				}
				var currentQty = parseFloat(qtyInput.value);
				if (isFinite(currentQty) && currentQty > 0) {
					var conv = convertQuantity(mat, currentQty, state.unit);
					var converted = targetUnit === 'cu_yd' ? conv.cubic_yards : conv.weight_tons;
					qtyInput.value = formatCleanNumber(converted);
				}
				state.unit = targetUnit;
				syncUnitControls(mat);
				renderQuote();
			});
		}

		qtyInput.addEventListener('input', function () {
			updateEquivalentDisplay();
			if (state.distanceMiles !== null) {
				state.selectedTruckId = '';
				renderQuote();
			}
		});

		qtyInput.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter') {
				ev.preventDefault();
				requestDistanceAndCalculate();
			}
		});

		zipInput.addEventListener('input', function () {
			var cleaned = String(zipInput.value || '').replace(/[^0-9]/g, '').slice(0, 5);
			if (zipInput.value !== cleaned) {
				zipInput.value = cleaned;
			}
			if (state.distanceZip && cleaned !== state.distanceZip) {
				state.distanceZip = '';
				state.distanceMiles = null;
				state.durationMinutes = null;
				state.lastQuote = null;
				resultPanel.hidden = true;
			}
		});

		zipInput.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter') {
				ev.preventDefault();
				requestDistanceAndCalculate();
			}
		});

		calcBtn.addEventListener('click', requestDistanceAndCalculate);

		// L x W x Depth coverage helper
		covToggle.addEventListener('click', function () {
			var open = covPanel.hidden;
			covPanel.hidden = !open;
			covToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		});

		[covLen, covWid, covDep].forEach(function (inp) {
			inp.addEventListener('input', updateCoveragePreview);
		});

		covApply.addEventListener('click', function () {
			var mat = getMaterial();
			if (!mat) {
				return;
			}
			var cov = calculateCoverage(covLen.value, covWid.value, covDep.value, mat.lbs_per_cu_yd);
			var applied = state.unit === 'cu_yd' ? cov.cubic_yards : cov.weight_tons;
			if (applied > 0) {
				qtyInput.value = formatCleanNumber(applied);
				updateEquivalentDisplay();
				if (state.distanceMiles !== null) {
					state.selectedTruckId = '';
					renderQuote();
				}
			}
		});

		// Fleet comparison toggle and truck override
		compareToggle.addEventListener('click', function () {
			var open = compareBody.hidden;
			compareBody.hidden = !open;
			compareToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		});

		fleetTbody.addEventListener('click', function (ev) {
			var target = ev.target;
			if (target && target.classList && target.classList.contains('axlemile-mini-btn')) {
				var truckId = target.getAttribute('data-truck-id');
				if (truckId) {
					state.selectedTruckId = truckId;
					renderQuote();
				}
			}
		});

		// Collapsible Click-to-Drop Dump-Pin Map inside Quote Form
		if (dropPinWrap && dropPinToggle && dropPinPanel) {
			dropPinToggle.addEventListener('click', function () {
				var open = dropPinPanel.hidden;
				dropPinPanel.hidden = !open;
				dropPinToggle.setAttribute('aria-expanded', open ? 'true' : 'false');

				if (open && window.AxleMileDropPin) {
					if (!dropPinInstance) {
						var mountOpts = {
							getZip: function () {
								return state.distanceZip || String(zipInput.value || '');
							},
							onCenterRequest: function (inst) {
								if (state.destinationLat !== null && state.destinationLng !== null) {
									inst.setView(state.destinationLat, state.destinationLng, state.coordsApproximate ? 10 : 14);
									return;
								}
								inst.centerOnZip(state.distanceZip || String(zipInput.value || ''));
							}
						};
						if (state.destinationLat !== null && state.destinationLng !== null) {
							mountOpts.initialLat = state.destinationLat;
							mountOpts.initialLng = state.destinationLng;
							mountOpts.initialZoom = state.coordsApproximate ? 10 : 14;
						}
						dropPinInstance = window.AxleMileDropPin.mount(dropPinPanel, mountOpts);
					}
					if (dropPinInstance) {
						dropPinInstance.invalidateSize();
					}
				}
			});
		}

		// Dispatch quote submission
		quoteForm.addEventListener('submit', function (ev) {
			ev.preventDefault();
			showFormError('');

			if (!state.lastQuote || !state.distanceZip) {
				showFormError(i18n.enterValidZip || 'Please calculate a delivery quote first.');
				return;
			}

			var buyerName = String(quoteForm.querySelector('.axlemile-buyer-name').value || '').trim();
			var buyerPhone = String(quoteForm.querySelector('.axlemile-buyer-phone').value || '').trim();
			var buyerEmail = String(quoteForm.querySelector('.axlemile-buyer-email').value || '').trim();
			var preferredDate = String(quoteForm.querySelector('.axlemile-preferred-date').value || '').trim();
			var deliveryAddr = String(quoteForm.querySelector('.axlemile-delivery-address').value || '').trim();
			var deliveryNotes = String(quoteForm.querySelector('.axlemile-delivery-notes').value || '').trim();
			var honeypot = String(quoteForm.querySelector('input[name="company_website"]').value || '');

			if (!buyerName || !buyerPhone || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(buyerEmail)) {
				showFormError(i18n.missingBuyerFields || 'Please enter your name, a valid email address, and your phone number.');
				return;
			}

			submitBtn.disabled = true;
			submitBtn.textContent = i18n.submitting || 'Sending request...';

			var fd = new FormData();
			fd.append('action', 'axlemile_submit_quote');
			fd.append('nonce', config.nonce);
			fd.append('company_website', honeypot);
			fd.append('buyer_name', buyerName);
			fd.append('buyer_phone', buyerPhone);
			fd.append('buyer_email', buyerEmail);
			fd.append('preferred_date', preferredDate);
			fd.append('delivery_address', deliveryAddr);
			fd.append('delivery_notes', deliveryNotes);
			fd.append('delivery_zip', state.distanceZip);
			fd.append('material_id', state.materialId);
			fd.append('quantity', String(qtyInput.value));
			fd.append('input_unit', state.unit);
			fd.append('selected_truck_id', state.lastQuote.selected.truck_id);
			if (dropLatInput && dropLngInput && dropLatInput.value && dropLngInput.value) {
				fd.append('drop_lat', dropLatInput.value);
				fd.append('drop_lng', dropLngInput.value);
			}
			if (config.originZip && config.originSig) {
				fd.append('origin_zip', config.originZip);
				fd.append('origin_sig', config.originSig);
			}

			fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: fd
			})
				.then(function (resp) {
					return resp.json();
				})
				.then(function (payload) {
					submitBtn.disabled = false;
					submitBtn.textContent = i18n.submitBtn || 'Send Load Request to Dispatch';

					if (!payload || !payload.success || !payload.data) {
						var msg = (payload && payload.data && payload.data.message) ? payload.data.message : (i18n.quoteFailed || 'Could not submit your quote request.');
						showFormError(msg);
						return;
					}

					var d = payload.data;
					var q = d.quote;

					confirmTicket.textContent = 'Ticket ' + d.ticketId;
					confirmCopy.textContent = 'Your load request was sent to ' + d.yardName + ' dispatch, and a copy was emailed to ' + d.buyerEmail + '.';

					while (confirmSummary.firstChild) {
						confirmSummary.removeChild(confirmSummary.firstChild);
					}

					function addSummaryLine(lbl, val) {
						var row = document.createElement('div');
						row.className = 'axlemile-confirm-line';
						var s1 = document.createElement('span');
						s1.textContent = lbl;
						var s2 = document.createElement('span');
						s2.className = 'axlemile-mono';
						s2.textContent = val;
						row.appendChild(s1);
						row.appendChild(s2);
						confirmSummary.appendChild(row);
					}

					var uWord = q.inputUnit === 'cord' ? 'cords' : (q.inputUnit === 'cu_yd' ? 'cu yd' : 'tons');
					addSummaryLine('Material', q.materialName + ' (' + formatCleanNumber(q.quantity) + ' ' + uWord + ')');
					addSummaryLine('Truck Plan', q.truckName + ' (' + q.trips + (q.trips === 1 ? ' trip' : ' trips') + ', ' + Number(q.distanceMiles).toFixed(1) + ' mi)');
					if (q.hasMaterialPrice) {
						addSummaryLine('Material Estimate', formatMoney(q.materialCost));
						addSummaryLine('Delivery Estimate', formatMoney(q.deliveryCost));
						addSummaryLine('Estimated Total', formatMoney(q.totalCost));
					} else {
						addSummaryLine('Estimated Delivery Total', formatMoney(q.deliveryCost));
					}
					if (d.dropLat !== null && d.dropLat !== undefined && d.dropLng !== null && d.dropLng !== undefined) {
						addSummaryLine('Dump Pin', Number(d.dropLat).toFixed(5) + ', ' + Number(d.dropLng).toFixed(5));
					}

					var sections = bodyEl.querySelectorAll('.axlemile-section, .axlemile-coverage-wrap, .axlemile-error-box, .axlemile-result-panel');
					for (var s = 0; s < sections.length; s++) {
						sections[s].style.display = 'none';
					}
					confirmPanel.hidden = false;
				})
				.catch(function () {
					submitBtn.disabled = false;
					submitBtn.textContent = i18n.submitBtn || 'Send Load Request to Dispatch';
					showFormError(i18n.quoteFailed || 'Could not submit your quote request. Please try again.');
				});
		});

		resetBtn.addEventListener('click', function () {
			confirmPanel.hidden = true;
			var sections = bodyEl.querySelectorAll('.axlemile-section, .axlemile-coverage-wrap, .axlemile-error-box, .axlemile-result-panel');
			for (var s = 0; s < sections.length; s++) {
				sections[s].style.display = '';
			}
			quoteForm.reset();
			if (dropPinInstance) {
				dropPinInstance.clearPin();
			} else if (dropLatInput && dropLngInput) {
				dropLatInput.value = '';
				dropLngInput.value = '';
			}
			if (dropPinPanel && dropPinToggle) {
				dropPinPanel.hidden = true;
				dropPinToggle.setAttribute('aria-expanded', 'false');
			}
			showFormError('');
			syncUnitControls(getMaterial());
		});

		// Initialize display state
		if (initialMat) {
			syncUnitControls(initialMat);
		}
	}

	function bootAll() {
		var nodes = document.querySelectorAll('.axlemile-calc[data-config]');
		for (var i = 0; i < nodes.length; i++) {
			if (!nodes[i].getAttribute('data-axlemile-ready')) {
				nodes[i].setAttribute('data-axlemile-ready', '1');
				initCalculator(nodes[i]);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootAll);
	} else {
		bootAll();
	}
})();
