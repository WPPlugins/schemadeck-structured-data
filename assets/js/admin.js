(function () {
	'use strict';

	function parseJsonField(field) {
		var value = field.value.trim();
		field.setCustomValidity('');
		field.classList.remove('schemadeck-is-invalid');

		if (!value) {
			return true;
		}

		try {
			var parsed = JSON.parse(value);
			if (parsed === null || typeof parsed !== 'object') {
				throw new Error('JSON root must be an object or array.');
			}
			if (field.hasAttribute('data-schemadeck-json-array') && !Array.isArray(parsed)) {
				throw new Error('JSON root must be an array.');
			}
			if (field.hasAttribute('data-schemadeck-json-object') && (Array.isArray(parsed) || parsed === null)) {
				throw new Error('JSON root must be an object.');
			}
			return true;
		} catch (error) {
			field.setCustomValidity((window.schemaDeckAdmin && window.schemaDeckAdmin.invalidJson) || 'Enter valid JSON.');
			field.classList.add('schemadeck-is-invalid');
			return false;
		}
	}

	function prepareLineFields(form) {
		form.querySelectorAll('[data-schemadeck-lines]').forEach(function (field) {
			var name = field.name;
			field.value.split(/\r?\n/).map(function (line) {
				return line.trim();
			}).filter(Boolean).forEach(function (line) {
				var input = document.createElement('input');
				input.type = 'hidden';
				input.name = name + '[]';
				input.value = line;
				form.appendChild(input);
			});
			field.disabled = true;
		});
	}

	function prepareMappings(form) {
		var valid = true;
		form.querySelectorAll('[data-schemadeck-repeater]').forEach(function (repeater) {
			repeater.querySelectorAll('.schemadeck-mapping__row').forEach(function (row, index) {
				var property = row.querySelector('[data-schemadeck-property]');
				if (!property) {
					return;
				}
				var key = property.value.trim();
				property.setCustomValidity('');
				if (!key) {
					row.querySelectorAll('[data-schemadeck-mapping-field]').forEach(function (field) {
						field.removeAttribute('name');
					});
					return;
				}
				if (!/^[A-Za-z][A-Za-z0-9]*(?:\.[A-Za-z][A-Za-z0-9]*)*$/.test(key)) {
					property.setCustomValidity('Use a valid schema property name.');
					valid = false;
					return;
				}
				row.querySelectorAll('[data-schemadeck-mapping-field]').forEach(function (field) {
					field.name = field.getAttribute('data-schemadeck-name').replace('%index%', index);
				});
			});
		});
		return valid;
	}

	function updateMappingCount(repeater) {
		var details = repeater.closest('details');
		var label = details && details.querySelector('summary span');
		if (!label) {
			return;
		}
		var count = Array.prototype.filter.call(
			repeater.querySelectorAll('[data-schemadeck-property]'),
			function (field) { return field.value.trim() !== ''; }
		).length;
		var config = window.schemaDeckAdmin || {};
		label.textContent = count === 1
			? (config.mappingSingular || '1 mapping')
			: (config.mappingPlural || '%d mappings').replace('%d', count);
	}

	function syncEditorJsonLock() {
		if (!window.wp || !wp.data || !wp.data.dispatch('core/editor')) {
			return;
		}
		var valid = true;
		document.querySelectorAll('[data-schemadeck-json]').forEach(function (field) {
			if (!parseJsonField(field)) {
				valid = false;
			}
		});
		if (valid) {
			wp.data.dispatch('core/editor').unlockPostSaving('schemadeck-invalid-json');
			if (wp.data.dispatch('core/notices')) {
				wp.data.dispatch('core/notices').removeNotice('schemadeck-invalid-json');
			}
		} else {
			wp.data.dispatch('core/editor').lockPostSaving('schemadeck-invalid-json');
			if (wp.data.dispatch('core/notices')) {
				wp.data.dispatch('core/notices').createErrorNotice(
					(window.schemaDeckAdmin && window.schemaDeckAdmin.invalidJson) || 'Enter valid JSON before continuing.',
					{id: 'schemadeck-invalid-json', isDismissible: false}
				);
			}
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-schemadeck-json]').forEach(function (field) {
			field.addEventListener('input', function () {
				field.setCustomValidity('');
				field.classList.remove('schemadeck-is-invalid');
				syncEditorJsonLock();
			});
			if (field.form) {
				field.form.addEventListener('submit', function (event) {
					if (!parseJsonField(field)) {
						event.preventDefault();
						field.reportValidity();
					}
				});
			}
		});

		document.querySelectorAll('form').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				if (!prepareMappings(form)) {
					event.preventDefault();
					var invalid = form.querySelector('[data-schemadeck-property]:invalid');
					if (invalid) {
						invalid.reportValidity();
					}
					return;
				}
				if (!event.defaultPrevented) {
					prepareLineFields(form);
				}
			});
		});

		document.querySelectorAll('[data-schemadeck-repeater]').forEach(function (repeater) {
			var add = repeater.querySelector('[data-schemadeck-add]');
			if (!add) {
				return;
			}
			add.addEventListener('click', function () {
				var rows = repeater.querySelectorAll('.schemadeck-mapping__row');
				if (!rows.length) {
					return;
				}
				var row = rows[rows.length - 1].cloneNode(true);
				row.querySelectorAll('input, select').forEach(function (input) {
					input.removeAttribute('name');
					if (input.type === 'checkbox') {
						input.checked = false;
					} else if (input.tagName === 'SELECT') {
						input.selectedIndex = 0;
					} else {
						input.value = '';
					}
				});
				repeater.insertBefore(row, add);
				row.querySelector('input').focus();
				updateMappingCount(repeater);
			});
			repeater.addEventListener('input', function () {
				updateMappingCount(repeater);
			});
			repeater.addEventListener('click', function (event) {
				if (!event.target.matches('[data-schemadeck-remove]')) {
					return;
				}
				var row = event.target.closest('.schemadeck-mapping__row');
				var rows = repeater.querySelectorAll('.schemadeck-mapping__row');
				if (rows.length === 1) {
					row.querySelectorAll('input, select').forEach(function (input) {
						if (input.type === 'checkbox') {
							input.checked = false;
						} else if (input.tagName === 'SELECT') {
							input.selectedIndex = 0;
						} else {
							input.value = '';
						}
					});
				} else {
					row.remove();
				}
				updateMappingCount(repeater);
			});
			updateMappingCount(repeater);
		});

		syncEditorJsonLock();

		document.querySelectorAll('[data-schemadeck-reset]').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				var message = (window.schemaDeckAdmin && window.schemaDeckAdmin.confirmReset) || 'Reset all SchemaDeck settings?';
				if (!window.confirm(message)) {
					event.preventDefault();
				}
			});
		});

		document.querySelectorAll('[data-schemadeck-copy]').forEach(function (button) {
			button.addEventListener('click', function () {
				var target = document.querySelector(button.getAttribute('data-schemadeck-copy'));
				if (!target) {
					return;
				}
				var text = target.textContent;
				var copied = window.schemaDeckAdmin && window.schemaDeckAdmin.copied ? window.schemaDeckAdmin.copied : 'Copied';
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(text).then(function () {
						var original = button.textContent;
						button.textContent = copied;
						window.setTimeout(function () { button.textContent = original; }, 1500);
					});
					return;
				}
				var area = document.createElement('textarea');
				area.value = text;
				area.setAttribute('readonly', '');
				area.style.position = 'fixed';
				area.style.opacity = '0';
				document.body.appendChild(area);
				area.select();
				document.execCommand('copy');
				area.remove();
			});
		});
	});
}());
