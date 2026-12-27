{{--
    Charges tab - keyboard only data entry (UI layer only).
    Adds focus movement between the existing cells; nothing about the form
    (x-model bindings, charges[idx][...] names, save/invoice logic) is changed.
--}}
<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0 0 8px; padding: 5px 9px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 3px; font-size: 10px; color: #475569;">
    <span style="font-weight: 700; color: #334155;"><i class="fa fa-keyboard-o"></i> KEYBOARD ENTRY</span>
    <span><b>Enter</b> next cell</span>
    <span><b>Shift+Enter</b> previous cell</span>
    <span><b>&larr;&rarr;</b> previous / next cell</span>
    <span><b>Ctrl+&larr;&rarr;</b> move inside text</span>
    <span><b>&uarr;&darr;</b> same column, next row</span>
    <span><b>Alt+&uarr;&darr;</b> on dropdowns</span>
    <span><b>Esc</b> close list</span>
    <span><b>Ctrl+Del</b> remove row</span>
</div>

<div style="display: none;"
     x-effect="if (activeTab === 'charges') { if (window.__cgTabSeen) { $nextTick(() => window.ChargesKeyboard && window.ChargesKeyboard.focusFirst()) } else { window.__cgTabSeen = true } }"></div>

<div style="display: none;"
     x-on:cg-add-row.window="addNewCharge(); $nextTick(() => window.ChargesKeyboard && window.ChargesKeyboard.focusLastRow())"
     x-on:cg-delete-row.window="let cgIdx = $event.detail.idx; removeCharge(cgIdx); $nextTick(() => window.ChargesKeyboard && window.ChargesKeyboard.focusRow(cgIdx))"></div>

<style>
    [data-cg-grid] tr:focus-within { outline: 1px solid #93c5fd; outline-offset: -1px; }
</style>

<script>
(function () {
    if (window.ChargesKeyboard) return;

    function gridOf(el) {
        return (el && el.closest) ? el.closest('[data-cg-grid]') : null;
    }
    function isShown(row) {
        return !!row && row.offsetParent !== null;
    }
    function rowIndex(row) {
        var n = parseInt(row.getAttribute('data-cg-row'), 10);
        return isNaN(n) ? 0 : n;
    }
    function cellsOf(row) {
        return Array.prototype.slice.call(row.querySelectorAll('[data-cg-col]')).sort(function (a, b) {
            return (parseInt(a.getAttribute('data-cg-col'), 10) || 0) - (parseInt(b.getAttribute('data-cg-col'), 10) || 0);
        });
    }
    function rowsOf(grid) {
        return Array.prototype.slice.call(grid.querySelectorAll('tr[data-cg-row]')).filter(isShown).sort(function (a, b) {
            return rowIndex(a) - rowIndex(b);
        });
    }
    function focusCell(row, col) {
        var list = cellsOf(row);
        if (!list.length) return false;
        list[Math.max(0, Math.min(col, list.length - 1))].focus();
        return true;
    }
    function step(el, dir) {
        var row = el.closest('tr[data-cg-row]');
        if (!row) return;
        var list = cellsOf(row);
        var i = list.indexOf(el);
        if (dir > 0 && i > -1 && i < list.length - 1) { list[i + 1].focus(); return; }
        if (dir < 0 && i > 0) { list[i - 1].focus(); return; }
        var grid = gridOf(row);
        if (!grid) return;
        var all = rowsOf(grid);
        var r = all.indexOf(row);
        if (dir > 0) {
            if (r > -1 && r < all.length - 1) { focusCell(all[r + 1], 0); return; }
            document.dispatchEvent(new CustomEvent('cg-add-row', { bubbles: true, detail: { row: rowIndex(row) } }));
        } else if (r > 0) {
            focusCell(all[r - 1], 999);
        }
    }
    function moveRow(el, dir) {
        var row = el.closest('tr[data-cg-row]');
        if (!row) return;
        var grid = gridOf(row);
        if (!grid) return;
        var all = rowsOf(grid);
        var r = all.indexOf(row);
        if (r === -1) return;
        var col = cellsOf(row).indexOf(el);
        var target = all[r + dir];
        if (target) focusCell(target, col < 0 ? 0 : col);
    }
    function comboData(el) {
        var host = el.closest('[x-data]');
        if (!host || !window.Alpine || typeof window.Alpine.$data !== 'function') return null;
        try {
            return window.Alpine.$data(host);
        } catch (err) {
            return null;
        }
    }
    function comboClose(el) {
        var data = comboData(el);
        if (!data) return;
        try { data.open = false; data.activeIndex = -1; } catch (err) {}
    }

    document.addEventListener('keydown', function (e) {
        var el = e.target;
        if (!el || !el.hasAttribute || !el.hasAttribute('data-cg-col')) return;
        if (!gridOf(el)) return;

        var isSelect = el.tagName === 'SELECT';
        var isCombo = el.hasAttribute('data-cg-combo');

        if (e.key === 'Enter') {
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            e.preventDefault();
            step(el, e.shiftKey ? -1 : 1);
            return;
        }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (e.ctrlKey || e.metaKey) return;
            if ((isSelect || isCombo) && !e.altKey) return;
            e.preventDefault();
            moveRow(el, e.key === 'ArrowDown' ? 1 : -1);
            return;
        }
        // Left / right always move between cells (dropdowns keep up/down for values).
        if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && !e.ctrlKey && !e.metaKey && !e.altKey && !e.shiftKey) {
            if (isCombo) comboClose(el);
            e.preventDefault();
            step(el, e.key === 'ArrowRight' ? 1 : -1);
            return;
        }
        if (e.key === 'Delete' && (e.ctrlKey || e.metaKey)) {
            var row = el.closest('tr[data-cg-row]');
            if (!row) return;
            var del = row.querySelector('button[title="Delete Row"]');
            if (del && del.disabled) return;
            e.preventDefault();
            document.dispatchEvent(new CustomEvent('cg-delete-row', { bubbles: true, detail: { idx: rowIndex(row) } }));
        }
    }, true);

    window.ChargesKeyboard = {
        focusFirst: function () {
            var grid = document.querySelector('[data-cg-grid]');
            if (!grid) return;
            var all = rowsOf(grid);
            if (all.length) focusCell(all[0], 0);
        },
        focusLastRow: function () {
            var grid = document.querySelector('[data-cg-grid]');
            if (!grid) return;
            var all = rowsOf(grid);
            if (all.length) focusCell(all[all.length - 1], 0);
        },
        focusRow: function (idx) {
            var grid = document.querySelector('[data-cg-grid]');
            if (!grid) return;
            var all = rowsOf(grid);
            if (!all.length) return;
            var wanted = parseInt(idx, 10) || 0;
            var target = all[all.length - 1];
            for (var i = 0; i < all.length; i++) {
                if (rowIndex(all[i]) >= wanted) { target = all[i]; break; }
            }
            focusCell(target, 0);
        }
    };
})();
</script>
