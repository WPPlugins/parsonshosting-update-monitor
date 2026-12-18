/* ParsonsHosting Update Monitor: Support tab "Copy details" (local clipboard only; nothing is sent). */
(function () {
	var btns = document.querySelectorAll('[data-phum-copy]');
	for (var i = 0; i < btns.length; i++) {
		btns[i].addEventListener('click', function () {
			var el = document.getElementById(this.getAttribute('data-phum-copy'));
			var b = this;
			if (!el) {
				return;
			}
			el.focus();
			el.select();
			var done = function () {
				b.textContent = (window.phumAdmin && phumAdmin.copied) || 'Copied';
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(el.value).then(done, function () {});
			} else {
				try { document.execCommand('copy'); done(); } catch (e) {}
			}
		});
	}
})();
