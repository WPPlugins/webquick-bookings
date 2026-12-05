/* WebQuick Bookings: admin helpers (media picker and custom field builder). */
(function ($) {
	'use strict';

	// Confirmation prompts (links and forms carry data-wqbk-confirm).
	$(document).on('click', 'a[data-wqbk-confirm]', function (e) {
		if (!window.confirm($(this).attr('data-wqbk-confirm'))) {
			e.preventDefault();
		}
	});
	$(document).on('submit', 'form[data-wqbk-confirm]', function (e) {
		if (!window.confirm($(this).attr('data-wqbk-confirm'))) {
			e.preventDefault();
		}
	});

	// Selects that reload the page when changed.
	$(document).on('change', 'select[data-wqbk-autosubmit]', function () {
		this.form.submit();
	});

	// Copy buttons (shortcodes).
	$(document).on('click', '[data-wqbk-copy]', function (e) {
		e.preventDefault();
		var btn = $(this);
		var text = btn.attr('data-wqbk-copy');
		function done() {
			var old = btn.text();
			btn.text(WQBK_ADMIN.copied);
			setTimeout(function () { btn.text(old); }, 1500);
		}
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done);
		} else {
			var area = $('<textarea>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
			area[0].select();
			try { document.execCommand('copy'); done(); } catch (err) { /* nothing to do */ }
			area.remove();
		}
	});

	// Image picker on the item form.
	$(document).on('click', '[data-wqbk-media-pick]', function (e) {
		e.preventDefault();
		var wrap = $(this).closest('.wqbk-media');
		var frame = wp.media({
			title: WQBK_ADMIN.chooseImage,
			button: { text: WQBK_ADMIN.useImage },
			library: { type: 'image' },
			multiple: false
		});
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			var url = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
			wrap.find('input[type="hidden"]').val(att.id);
			wrap.find('.wqbk-media-preview').empty().append($('<img>', { src: url, alt: '' }));
		});
		frame.open();
	});

	$(document).on('click', '[data-wqbk-media-clear]', function (e) {
		e.preventDefault();
		var wrap = $(this).closest('.wqbk-media');
		wrap.find('input[type="hidden"]').val('0');
		wrap.find('.wqbk-media-preview').empty();
	});

	// Custom field builder.
	var list = $('#wqbk-fields-list');
	if (!list.length) {
		return;
	}

	function toggleOptions(row) {
		row.find('.wqbk-fr-options').toggle(row.find('select').val() === 'select');
	}

	list.children().each(function () { toggleOptions($(this)); });

	$('#wqbk-add-field').on('click', function () {
		var next = parseInt(list.attr('data-next'), 10) || 0;
		var html = $('#wqbk-field-template').html().replace(/__INDEX__/g, String(next));
		list.attr('data-next', next + 1);
		var row = $(html);
		list.append(row);
		toggleOptions(row);
		row.find('input[type="text"]').first().trigger('focus');
	});

	list.on('change', 'select', function () { toggleOptions($(this).closest('.wqbk-field-row')); });

	list.on('click', '[data-wqbk-remove]', function () {
		$(this).closest('.wqbk-field-row').remove();
	});
	list.on('click', '[data-wqbk-up]', function () {
		var row = $(this).closest('.wqbk-field-row');
		row.prev().before(row);
	});
	list.on('click', '[data-wqbk-down]', function () {
		var row = $(this).closest('.wqbk-field-row');
		row.next().after(row);
	});
})(jQuery);
