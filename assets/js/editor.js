(function ($) {
	'use strict';
	function register() {
		if (!window.elementor || !elementor.modules.controls.Select2 || !window.wcpoProductSearch) { return; }
		var Base = elementor.modules.controls.Select2;
		var View = Base.extend({
			getSelect2DefaultOptions: function () {
				var options = Base.prototype.getSelect2DefaultOptions.apply(this, arguments);
				options.minimumInputLength = 0;
				options.placeholder = wcpoProductSearch.placeholder;
				options.ajax = {
					url: wcpoProductSearch.url, dataType: 'json', delay: 250,
					data: function (params) { return { action: 'wcpo_search_products', nonce: wcpoProductSearch.nonce, q: params.term || '', page: params.page || 1 }; },
					processResults: function (data) { return data; }
				};
				return options;
			},
			applySavedValue: function () {
				Base.prototype.applySavedValue.apply(this, arguments);
				var value = this.getControlValue(), self = this;
				if (!value || this.ui.select.find('option').filter(function () { return this.value === String(value); }).length) { return; }
				$.getJSON(wcpoProductSearch.url, { action: 'wcpo_search_products', nonce: wcpoProductSearch.nonce, id: value }).done(function (data) {
					if (self.isDestroyed || String(self.getControlValue()) !== String(value) || !data.results || !data.results.length) { return; }
					var item = data.results[0];
					self.ui.select.append(new Option(item.text, item.id, true, true)).trigger('change');
				});
			}
		});
		elementor.addControlView('wcpo-product-search', View);
	}
	$(window).on('elementor/init', register);
	if (window.elementor && elementor.modules) { register(); }
})(jQuery);