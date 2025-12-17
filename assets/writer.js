/* ProductMuse: fills the product description editors with the drafted copy. */
(function ($) {
	'use strict';

	// Put HTML into a classic editor, whether it is in Visual or Text mode.
	function setEditor(id, html) {
		var ed = window.tinymce && window.tinymce.get(id);
		if (ed && !ed.isHidden()) {
			ed.setContent(html);
			ed.fire('change');
		} else {
			$('#' + id).val(html).trigger('change');
		}
	}

	function getEditor(id) {
		var ed = window.tinymce && window.tinymce.get(id);
		return (ed && !ed.isHidden() ? ed.getContent() : $('#' + id).val()) || '';
	}

	$(document).on('click', '#productmuse-go', function () {
		var $btn = $(this), $msg = $('#productmuse-msg'), $spin = $('#productmuse-spin');
		var title = $.trim($('#title').val() || '');

		if (!title) {
			$msg.text(PRODUCTMUSE.i18n.noTitle);
			return;
		}
		if (($.trim(getEditor('content')) || $.trim(getEditor('excerpt'))) && !window.confirm(PRODUCTMUSE.i18n.confirm)) {
			return;
		}

		$btn.prop('disabled', true);
		$spin.addClass('is-active');
		$msg.text(PRODUCTMUSE.i18n.working);

		$.post(PRODUCTMUSE.ajax, {
			action: 'productmuse_write',
			_ajax_nonce: PRODUCTMUSE.nonce,
			product: $btn.data('product'),
			title: title,
			notes: $('#productmuse-notes').val(),
			tone: $('#productmuse-tone').val()
		}).done(function (res) {
			if (res && res.success) {
				setEditor('content', res.data.description);
				setEditor('excerpt', res.data.short_description);
				$msg.text(PRODUCTMUSE.i18n.done);
			} else {
				$msg.text((res && res.data && res.data.message) || 'Error');
			}
		}).fail(function (xhr) {
			var r = xhr.responseJSON;
			$msg.text((r && r.data && r.data.message) || xhr.statusText || 'Error');
		}).always(function () {
			$btn.prop('disabled', false);
			$spin.removeClass('is-active');
		});
	});
})(jQuery);
