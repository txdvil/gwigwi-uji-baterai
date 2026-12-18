(function () {
	document.querySelectorAll('.gub').forEach(function (box) {
		var table = box.querySelector('.gub-table'), tbody = table.tBodies[0];
		var search = box.querySelector('.gub-search'), brand = box.querySelector('.gub-brand');
		function filter() {
			var q = (search.value || '').toLowerCase(), b = brand.value;
			Array.prototype.forEach.call(tbody.rows, function (tr) {
				var ok = (!q || tr.textContent.toLowerCase().indexOf(q) > -1) && (!b || tr.getAttribute('data-brand') === b);
				tr.style.display = ok ? '' : 'none';
			});
		}
		search.addEventListener('input', filter);
		brand.addEventListener('change', filter);
		table.querySelectorAll('th').forEach(function (th, i) {
			function sort() {
				var num = /int|num/.test(th.getAttribute('data-type')), dir = th.classList.contains('desc') ? 1 : -1;
				if (!th.classList.contains('asc') && !th.classList.contains('desc')) { dir = num ? -1 : 1; }
				table.querySelectorAll('th').forEach(function (x) { x.classList.remove('asc', 'desc'); });
				th.classList.add(dir > 0 ? 'asc' : 'desc');
				var rows = Array.prototype.slice.call(tbody.rows);
				rows.sort(function (a, b) {
					var x = a.cells[i].getAttribute('data-v'), y = b.cells[i].getAttribute('data-v');
					if (x === '' && y !== '') { return 1; }
					if (y === '' && x !== '') { return -1; }
					if (num) { return (parseFloat(x) - parseFloat(y)) * dir; }
					return x.localeCompare(y, 'id') * dir;
				});
				rows.forEach(function (r) { tbody.appendChild(r); });
			}
			th.addEventListener('click', sort);
			th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); } });
		});
	});
})();
