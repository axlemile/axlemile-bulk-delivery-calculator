/**
 * AxleMile Bulk Delivery Calculator - WordPress Admin Dynamic Table Controls
 * Plain readable vanilla JS with zero external dependencies.
 */
(function () {
	'use strict';

	function bootAdmin() {
		var form = document.getElementById('axlemile-settings-form');
		if (!form) {
			return;
		}

		var cfg = window.axlemileAdminConfig || {};
		var optionKey = cfg.optionKey || 'axlemile_bdc_settings';
		var maxTrucks = Number(cfg.maxTrucks) || 5;
		var maxMaterials = Number(cfg.maxMaterials) || 50;
		var i18n = cfg.i18n || {};

		var materialsBody = document.getElementById('axlemile-materials-body');
		var addMaterialBtn = document.getElementById('axlemile-add-material');
		var fleetBody = document.getElementById('axlemile-fleet-body');
		var addTruckBtn = document.getElementById('axlemile-add-truck');
		var colorPicker = document.getElementById('axlemile-accent-picker');
		var colorInput = document.getElementById('axlemile-accent-color');
		var originZipInput = document.getElementById('axlemile-origin-zip');

		if (colorPicker && colorInput) {
			colorPicker.addEventListener('input', function () {
				colorInput.value = colorPicker.value.toUpperCase();
			});
			colorInput.addEventListener('input', function () {
				var val = colorInput.value.trim();
				if (/^#[0-9A-Fa-f]{6}$/.test(val)) {
					colorPicker.value = val;
				}
			});
		}

		if (originZipInput) {
			originZipInput.addEventListener('input', function () {
				originZipInput.value = originZipInput.value.replace(/[^0-9]/g, '').slice(0, 5);
			});
		}

		function createMaterialRow(data) {
			var idx = materialsBody.querySelectorAll('tr.axlemile-material-row').length;
			var isCord = data.price_unit === 'cord';
			var tr = document.createElement('tr');
			tr.className = 'axlemile-material-row';

			// Column 1: ID + Name
			var tdName = document.createElement('td');
			var hiddenId = document.createElement('input');
			hiddenId.type = 'hidden';
			hiddenId.name = optionKey + '[materials][' + idx + '][id]';
			hiddenId.value = data.id || '';
			var nameInp = document.createElement('input');
			nameInp.type = 'text';
			nameInp.name = optionKey + '[materials][' + idx + '][name]';
			nameInp.value = data.name || '';
			nameInp.className = 'regular-text';
			nameInp.required = true;
			nameInp.placeholder = 'e.g. #57 Crushed Limestone';
			tdName.appendChild(hiddenId);
			tdName.appendChild(nameInp);
			tr.appendChild(tdName);

			// Column 2: Density
			var tdDensity = document.createElement('td');
			var unitWrap = document.createElement('div');
			unitWrap.className = 'axlemile-unit-input';
			var densityInp = document.createElement('input');
			densityInp.type = 'number';
			densityInp.name = optionKey + '[materials][' + idx + '][lbs_per_cu_yd]';
			densityInp.value = data.lbs_per_cu_yd !== undefined ? String(data.lbs_per_cu_yd) : '2700';
			densityInp.min = '100';
			densityInp.max = '20000';
			densityInp.step = '1';
			densityInp.className = 'small-text axlemile-mono';
			densityInp.required = true;
			var unitLabel = document.createElement('span');
			unitLabel.className = 'axlemile-density-unit';
			unitLabel.textContent = isCord ? (i18n.lbsPerCord || 'lbs/cord') : (i18n.lbsPerYd || 'lbs/cu yd');
			unitWrap.appendChild(densityInp);
			unitWrap.appendChild(unitLabel);
			tdDensity.appendChild(unitWrap);
			tr.appendChild(tdDensity);

			// Column 3: Unit Price
			var tdPrice = document.createElement('td');
			var priceInp = document.createElement('input');
			priceInp.type = 'number';
			priceInp.name = optionKey + '[materials][' + idx + '][unit_price]';
			priceInp.value = data.unit_price !== undefined ? Number(data.unit_price).toFixed(2) : '0.00';
			priceInp.min = '0';
			priceInp.step = '0.01';
			priceInp.className = 'small-text axlemile-mono';
			priceInp.placeholder = '0.00';
			tdPrice.appendChild(priceInp);
			tr.appendChild(tdPrice);

			// Column 4: Price Unit
			var tdUnit = document.createElement('td');
			var unitSel = document.createElement('select');
			unitSel.name = optionKey + '[materials][' + idx + '][price_unit]';
			unitSel.className = 'axlemile-price-unit-select';
			var units = [
				{ value: 'ton', label: 'Per Ton' },
				{ value: 'cu_yd', label: 'Per Cu Yd' },
				{ value: 'cord', label: 'Per Cord' }
			];
			for (var u = 0; u < units.length; u++) {
				var opt = document.createElement('option');
				opt.value = units[u].value;
				opt.textContent = units[u].label;
				if ((data.price_unit || 'ton') === units[u].value) {
					opt.selected = true;
				}
				unitSel.appendChild(opt);
			}
			tdUnit.appendChild(unitSel);
			tr.appendChild(tdUnit);

			// Column 5: Coverage Helper
			var tdCov = document.createElement('td');
			tdCov.className = 'axlemile-center-cell';
			var covChk = document.createElement('input');
			covChk.type = 'checkbox';
			covChk.name = optionKey + '[materials][' + idx + '][supports_coverage]';
			covChk.value = '1';
			covChk.className = 'axlemile-coverage-check';
			covChk.checked = !isCord && Boolean(data.supports_coverage);
			covChk.disabled = isCord;
			tdCov.appendChild(covChk);
			tr.appendChild(tdCov);

			// Column 6: Remove
			var tdAct = document.createElement('td');
			var remBtn = document.createElement('button');
			remBtn.type = 'button';
			remBtn.className = 'button button-link-delete axlemile-remove-material';
			remBtn.textContent = i18n.remove || 'Remove';
			tdAct.appendChild(remBtn);
			tr.appendChild(tdAct);

			return tr;
		}

		function createTruckRow(data) {
			var idx = fleetBody.querySelectorAll('tr.axlemile-truck-row').length;
			var tr = document.createElement('tr');
			tr.className = 'axlemile-truck-row';

			var tdName = document.createElement('td');
			var hiddenId = document.createElement('input');
			hiddenId.type = 'hidden';
			hiddenId.name = optionKey + '[fleet][' + idx + '][id]';
			hiddenId.value = data.id || '';
			var nameInp = document.createElement('input');
			nameInp.type = 'text';
			nameInp.name = optionKey + '[fleet][' + idx + '][name]';
			nameInp.value = data.name || '';
			nameInp.className = 'regular-text';
			nameInp.required = true;
			nameInp.placeholder = 'e.g. Quad-Axle Dump';
			tdName.appendChild(hiddenId);
			tdName.appendChild(nameInp);
			tr.appendChild(tdName);

			var numSpecs = [
				{ key: 'max_tons', val: data.max_tons || '12', min: '0.5', max: '100', step: '0.1' },
				{ key: 'max_yards', val: data.max_yards || '10', min: '0.5', max: '150', step: '0.1' },
				{ key: 'base_fee', val: data.base_fee || '125.00', min: '0', max: '', step: '0.01' },
				{ key: 'per_mile', val: data.per_mile || '4.50', min: '0', max: '', step: '0.01' },
				{ key: 'free_miles', val: data.free_miles || '0', min: '0', max: '', step: '0.5' },
				{ key: 'max_radius', val: data.max_radius || '60', min: '1', max: '500', step: '1' }
			];

			for (var n = 0; n < numSpecs.length; n++) {
				var td = document.createElement('td');
				var inp = document.createElement('input');
				inp.type = 'number';
				inp.name = optionKey + '[fleet][' + idx + '][' + numSpecs[n].key + ']';
				inp.value = String(numSpecs[n].val);
				inp.min = numSpecs[n].min;
				if (numSpecs[n].max) {
					inp.max = numSpecs[n].max;
				}
				inp.step = numSpecs[n].step;
				inp.className = 'small-text axlemile-mono';
				inp.required = true;
				td.appendChild(inp);
				tr.appendChild(td);
			}

			var tdAct = document.createElement('td');
			var remBtn = document.createElement('button');
			remBtn.type = 'button';
			remBtn.className = 'button button-link-delete axlemile-remove-truck';
			remBtn.textContent = i18n.remove || 'Remove';
			tdAct.appendChild(remBtn);
			tr.appendChild(tdAct);

			return tr;
		}

		function reindexRows(tbody, rowSelector, groupKey) {
			var rows = tbody.querySelectorAll(rowSelector);
			for (var i = 0; i < rows.length; i++) {
				var fields = rows[i].querySelectorAll('input, select');
				for (var j = 0; j < fields.length; j++) {
					var name = fields[j].getAttribute('name');
					if (name) {
						fields[j].setAttribute('name', name.replace(new RegExp('\\[' + groupKey + '\\]\\[\\d+\\]'), '[' + groupKey + '][' + i + ']'));
					}
				}
			}
		}

		function syncAddTruckButton() {
			if (!addTruckBtn || !fleetBody) {
				return;
			}
			var count = fleetBody.querySelectorAll('tr.axlemile-truck-row').length;
			addTruckBtn.disabled = count >= maxTrucks;
		}

		if (addMaterialBtn && materialsBody) {
			addMaterialBtn.addEventListener('click', function () {
				if (materialsBody.querySelectorAll('tr.axlemile-material-row').length >= maxMaterials) {
					return;
				}
				var row = createMaterialRow({
					name: '',
					lbs_per_cu_yd: 2700,
					unit_price: 0,
					price_unit: 'ton',
					supports_coverage: true
				});
				materialsBody.appendChild(row);
				reindexRows(materialsBody, 'tr.axlemile-material-row', 'materials');
				var firstText = row.querySelector('input[type="text"]');
				if (firstText) {
					firstText.focus();
				}
			});
		}

		var presetButtons = document.querySelectorAll('.axlemile-preset-btn');
		for (var p = 0; p < presetButtons.length; p++) {
			presetButtons[p].addEventListener('click', function () {
				if (!materialsBody || materialsBody.querySelectorAll('tr.axlemile-material-row').length >= maxMaterials) {
					return;
				}
				var row = createMaterialRow({
					name: this.getAttribute('data-name') || '',
					lbs_per_cu_yd: Number(this.getAttribute('data-density')) || 2700,
					unit_price: Number(this.getAttribute('data-price')) || 0,
					price_unit: this.getAttribute('data-unit') || 'ton',
					supports_coverage: this.getAttribute('data-coverage') === '1'
				});
				materialsBody.appendChild(row);
				reindexRows(materialsBody, 'tr.axlemile-material-row', 'materials');
			});
		}

		if (materialsBody) {
			materialsBody.addEventListener('click', function (ev) {
				if (ev.target && ev.target.classList.contains('axlemile-remove-material')) {
					var rows = materialsBody.querySelectorAll('tr.axlemile-material-row');
					if (rows.length <= 1) {
						window.alert(i18n.minOneMaterial || 'At least one material SKU is required.');
						return;
					}
					var tr = ev.target.closest('tr');
					if (tr) {
						tr.remove();
						reindexRows(materialsBody, 'tr.axlemile-material-row', 'materials');
					}
				}
			});

			materialsBody.addEventListener('change', function (ev) {
				if (ev.target && ev.target.classList.contains('axlemile-price-unit-select')) {
					var tr = ev.target.closest('tr');
					if (!tr) {
						return;
					}
					var isCord = ev.target.value === 'cord';
					var covCheck = tr.querySelector('.axlemile-coverage-check');
					var unitLbl = tr.querySelector('.axlemile-density-unit');
					if (covCheck) {
						if (isCord) {
							covCheck.checked = false;
						}
						covCheck.disabled = isCord;
					}
					if (unitLbl) {
						unitLbl.textContent = isCord ? (i18n.lbsPerCord || 'lbs/cord') : (i18n.lbsPerYd || 'lbs/cu yd');
					}
				}
			});
		}

		if (addTruckBtn && fleetBody) {
			addTruckBtn.addEventListener('click', function () {
				var count = fleetBody.querySelectorAll('tr.axlemile-truck-row').length;
				if (count >= maxTrucks) {
					window.alert(i18n.maxTrucksMsg || 'You can configure up to 5 trucks in your fleet.');
					return;
				}
				var row = createTruckRow({});
				fleetBody.appendChild(row);
				reindexRows(fleetBody, 'tr.axlemile-truck-row', 'fleet');
				syncAddTruckButton();
				var firstText = row.querySelector('input[type="text"]');
				if (firstText) {
					firstText.focus();
				}
			});

			fleetBody.addEventListener('click', function (ev) {
				if (ev.target && ev.target.classList.contains('axlemile-remove-truck')) {
					var rows = fleetBody.querySelectorAll('tr.axlemile-truck-row');
					if (rows.length <= 1) {
						window.alert(i18n.minOneTruck || 'At least one dump truck is required.');
						return;
					}
					var tr = ev.target.closest('tr');
					if (tr) {
						tr.remove();
						reindexRows(fleetBody, 'tr.axlemile-truck-row', 'fleet');
						syncAddTruckButton();
					}
				}
			});

			syncAddTruckButton();
		}

		form.addEventListener('submit', function () {
			if (materialsBody) {
				reindexRows(materialsBody, 'tr.axlemile-material-row', 'materials');
			}
			if (fleetBody) {
				reindexRows(fleetBody, 'tr.axlemile-truck-row', 'fleet');
			}
		});

		// AxleMile Cloud Key & Entitlement controls
		var cloudKeyInput = document.getElementById('axlemile-cloud-api-key');
		var cloudSyncBtn = document.getElementById('axlemile-cloud-sync-btn');
		var cloudDisconnectBtn = document.getElementById('axlemile-cloud-disconnect-btn');
		var cloudImportChk = document.getElementById('axlemile-cloud-import-catalog');
		var cloudFeedback = document.getElementById('axlemile-cloud-feedback');
		var cloudStatusPill = document.getElementById('axlemile-cloud-status-pill');
		var cloudStartCta = document.getElementById('axlemile-cloud-start-cta');
		var cloudUpgradeCta = document.getElementById('axlemile-cloud-upgrade-cta');
		var wcEntitlementPill = document.getElementById('axlemile-wc-entitlement-pill');
		var cloudDetailsRow = document.getElementById('axlemile-cloud-details-row');
		var cloudPushRow = document.getElementById('axlemile-cloud-push-row');
		var cloudYardNameEl = document.getElementById('axlemile-cloud-yard-name');
		var cloudLastSyncEl = document.getElementById('axlemile-cloud-last-sync');
		var cloudHostedWrap = document.getElementById('axlemile-cloud-hosted-wrap');
		var cloudHostedUrlInput = document.getElementById('axlemile-cloud-hosted-url');
		var cloudOpenHostedLink = document.getElementById('axlemile-open-hosted-url');
		var cloudCopyHostedBtn = document.getElementById('axlemile-copy-hosted-url');
		var cloudPushCheckbox = document.getElementById('axlemile-cloud-push-tickets');

		function applyCloudStatusBadge(label, state, entitled) {
			if (cloudStatusPill) {
				cloudStatusPill.textContent = label || (i18n.standaloneLabel || 'Not Connected - Free Page Calculator Mode');
				cloudStatusPill.classList.remove('is-active', 'is-trial', 'is-expired', 'is-inactive');
				if (state === 'active') {
					cloudStatusPill.classList.add('is-active');
				} else if (state === 'trial') {
					cloudStatusPill.classList.add('is-trial');
				} else if (state === 'expired') {
					cloudStatusPill.classList.add('is-expired');
				} else {
					cloudStatusPill.classList.add('is-inactive');
				}
			}
			if (cloudStartCta) {
				cloudStartCta.hidden = state !== 'disconnected';
			}
			if (cloudUpgradeCta) {
				cloudUpgradeCta.hidden = state !== 'expired';
			}
			if (wcEntitlementPill) {
				wcEntitlementPill.textContent = entitled
					? (i18n.keyActiveLabel || 'Cloud Key Active')
					: (i18n.keyRequiredLbl || 'Cloud Key Required');
				wcEntitlementPill.classList.remove('is-active', 'is-expired');
				wcEntitlementPill.classList.add(entitled ? 'is-active' : 'is-expired');
			}
		}

		function showCloudFeedback(msg, isError) {
			if (!cloudFeedback) {
				return;
			}
			if (!msg) {
				cloudFeedback.hidden = true;
				cloudFeedback.textContent = '';
				cloudFeedback.classList.remove('is-error', 'is-success');
				return;
			}
			cloudFeedback.textContent = msg;
			cloudFeedback.classList.toggle('is-error', Boolean(isError));
			cloudFeedback.classList.toggle('is-success', !isError);
			cloudFeedback.hidden = false;
		}

		if (cloudSyncBtn && cfg.ajaxUrl && cfg.nonce) {
			cloudSyncBtn.addEventListener('click', function () {
				showCloudFeedback('', false);
				cloudSyncBtn.disabled = true;
				var prevText = cloudSyncBtn.textContent;
				cloudSyncBtn.textContent = i18n.syncing || 'Connecting to AxleMile Cloud...';

				var fd = new FormData();
				fd.append('action', 'axlemile_cloud_sync');
				fd.append('nonce', cfg.nonce);
				fd.append('api_key', cloudKeyInput ? String(cloudKeyInput.value || '').trim() : '');
				fd.append('import_catalog', cloudImportChk && cloudImportChk.checked ? '1' : '0');

				fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: fd
				})
					.then(function (resp) {
						return resp.json();
					})
					.then(function (payload) {
						cloudSyncBtn.disabled = false;
						cloudSyncBtn.textContent = prevText;

						if (!payload || !payload.success || !payload.data) {
							var errMsg = (payload && payload.data && payload.data.message) ? payload.data.message : (i18n.syncFailed || 'Could not connect to AxleMile Cloud.');
							showCloudFeedback(errMsg, true);
							return;
						}

						var d = payload.data;
						if (cloudKeyInput) {
							cloudKeyInput.value = '';
							if (d.maskedKey) {
								cloudKeyInput.placeholder = d.maskedKey;
							}
						}
						applyCloudStatusBadge(
							d.statusBadge || (i18n.connectedLabel || 'Connected'),
							d.statusState || (d.entitled ? 'active' : 'expired'),
							Boolean(d.entitled)
						);
						if (cloudDisconnectBtn) {
							cloudDisconnectBtn.hidden = false;
						}
						if (cloudDetailsRow) {
							cloudDetailsRow.hidden = false;
						}
						if (cloudPushRow) {
							cloudPushRow.hidden = false;
						}
						if (cloudYardNameEl && d.yardName) {
							cloudYardNameEl.textContent = d.yardName;
						}
						if (cloudLastSyncEl && d.lastSync) {
							cloudLastSyncEl.textContent = d.lastSync;
						}
						if (cloudHostedWrap && cloudHostedUrlInput && cloudOpenHostedLink) {
							if (d.hostedUrl) {
								cloudHostedUrlInput.value = d.hostedUrl;
								cloudOpenHostedLink.href = d.hostedUrl;
								cloudHostedWrap.hidden = false;
							} else {
								cloudHostedWrap.hidden = true;
							}
						}

						var msg = i18n.syncSuccess || 'Connected and synced with AxleMile Cloud.';
						if (d.importedCatalog && (d.importedMaterials > 0 || d.importedTrucks > 0)) {
							msg += ' Imported ' + d.importedMaterials + ' materials and ' + d.importedTrucks + ' trucks. Reload this page to view imported rows.';
						}
						showCloudFeedback(msg, !d.entitled);
					})
					.catch(function () {
						cloudSyncBtn.disabled = false;
						cloudSyncBtn.textContent = prevText;
						showCloudFeedback(i18n.syncFailed || 'Could not connect to AxleMile Cloud.', true);
					});
			});
		}

		if (cloudDisconnectBtn && cfg.ajaxUrl && cfg.nonce) {
			cloudDisconnectBtn.addEventListener('click', function () {
				showCloudFeedback('', false);
				cloudDisconnectBtn.disabled = true;
				var prevText = cloudDisconnectBtn.textContent;
				cloudDisconnectBtn.textContent = i18n.disconnecting || 'Disconnecting...';

				var fd = new FormData();
				fd.append('action', 'axlemile_cloud_disconnect');
				fd.append('nonce', cfg.nonce);

				fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: fd
				})
					.then(function (resp) {
						return resp.json();
					})
					.then(function (payload) {
						cloudDisconnectBtn.disabled = false;
						cloudDisconnectBtn.textContent = prevText;
						if (!payload || !payload.success) {
							showCloudFeedback('Could not disconnect right now.', true);
							return;
						}

						var d = payload.data || {};
						if (cloudKeyInput) {
							cloudKeyInput.value = '';
							cloudKeyInput.placeholder = 'axm_live_...';
						}
						applyCloudStatusBadge(
							d.statusBadge || (i18n.standaloneLabel || 'Not Connected - Free Page Calculator Mode'),
							'disconnected',
							false
						);
						cloudDisconnectBtn.hidden = true;
						if (cloudDetailsRow) {
							cloudDetailsRow.hidden = true;
						}
						if (cloudPushRow) {
							cloudPushRow.hidden = true;
						}
						if (cloudPushCheckbox) {
							cloudPushCheckbox.checked = false;
						}
						showCloudFeedback(i18n.disconnected || 'Disconnected from AxleMile Cloud. Standalone [axlemile_calculator] page calculator stays active in free mode.', false);
					})
					.catch(function () {
						cloudDisconnectBtn.disabled = false;
						cloudDisconnectBtn.textContent = prevText;
						showCloudFeedback('Could not disconnect right now.', true);
					});
			});
		}

		if (cloudCopyHostedBtn && cloudHostedUrlInput) {
			cloudCopyHostedBtn.addEventListener('click', function () {
				var val = cloudHostedUrlInput.value;
				if (!val) {
					return;
				}
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(val).then(function () {
						cloudCopyHostedBtn.textContent = i18n.copied || 'Copied';
						window.setTimeout(function () {
							cloudCopyHostedBtn.textContent = i18n.copyLink || 'Copy Link';
						}, 1800);
					});
				} else {
					cloudHostedUrlInput.focus();
					cloudHostedUrlInput.select();
				}
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootAdmin);
	} else {
		bootAdmin();
	}
})();
