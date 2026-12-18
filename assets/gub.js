(function () {
	document.querySelectorAll('.gub').forEach(function (box) {
		var list = box.querySelector('.gub-list'), empty = box.querySelector('.gub-empty');
		var search = box.querySelector('.gub-search'), brand = box.querySelector('.gub-brand'), sort = box.querySelector('.gub-sort');
		var cards = Array.prototype.slice.call(list.children);
		function apply() {
			var q = (search.value || '').toLowerCase(), b = brand ? brand.value : '', shown = 0;
			cards.forEach(function (c) {
				var ok = (!q || c.textContent.toLowerCase().indexOf(q) > -1) && (!b || c.getAttribute('data-brand') === b);
				c.hidden = !ok; if (ok) { shown++; }
			});
			empty.hidden = shown > 0;
		}
		function order() {
			var k = sort.value, asc = (k === 'charge' || k === 'gaming');
			cards.sort(function (a, c) {
				var x = a.getAttribute('data-' + k), y = c.getAttribute('data-' + k);
				if (x === '' && y !== '') { return 1; }
				if (y === '' && x !== '') { return -1; }
				if (k === 'tested') { return y.localeCompare(x); }
				return asc ? parseFloat(x) - parseFloat(y) : parseFloat(y) - parseFloat(x);
			});
			cards.forEach(function (c, i) { list.appendChild(c); var r = c.querySelector('.gub-rank'); if (r) { r.textContent = i + 1; } });
		}
		search.addEventListener('input', apply);
		if (brand) { brand.addEventListener('change', apply); }
		sort.addEventListener('change', order);
	});
})();
