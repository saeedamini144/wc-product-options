(function ($) {
	'use strict';

	$(function () {
		if ($.fn.wpColorPicker) {
			$('.wcpo-color-field').wpColorPicker();
		}
	});

	$(document).on('click', '.wcpo-media-select', function (event) {
		event.preventDefault();

		if (!window.wp || !window.wp.media) {
			return;
		}

		var field = $(this).closest('.wcpo-media-field');
		var type = field.data('type');
		var i18n = window.wcpoAdminI18n || { title: 'Select file', button: 'Use this file' };
		var frame = window.wp.media({
			title: i18n.title,
			button: { text: i18n.button },
			multiple: false,
			library: type === 'image' ? { type: 'image' } : {}
		});

		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			var url = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;

			field.find('input[type="hidden"]').val(attachment.id);
			field.find('.wcpo-media-preview').html($('<img>').attr('src', url).attr('alt', ''));
			field.find('.wcpo-media-remove').show();
		});

		frame.open();
	});

	$(document).on('click', '.wcpo-media-remove', function (event) {
		event.preventDefault();

		var field = $(this).closest('.wcpo-media-field');
		field.find('input[type="hidden"]').val('');
		field.find('.wcpo-media-preview').empty();
		$(this).hide();
	});
})(jQuery);
