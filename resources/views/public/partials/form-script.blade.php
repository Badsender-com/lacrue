<script nonce="{{ $cspNonce ?? '' }}">
// Amélioration progressive : sans JavaScript, tous les champs et tous les médias restent visibles.
(function () {
    var form = document.querySelector('form[data-settings]');
    if (!form) return;
    document.querySelectorAll('[data-js]').forEach(function (el) { el.hidden = false; });

    var timeFields = form.querySelectorAll('[data-for]');
    function syncFrequency() {
        var checked = form.querySelector('input[name="frequency"]:checked');
        var value = checked ? checked.value : 'daily';
        timeFields.forEach(function (el) { el.hidden = el.getAttribute('data-for') !== value; });
    }

    form.addEventListener('change', function (e) {
        if (e.target.name === 'frequency') syncFrequency();
    });
    syncFrequency();

    // Départements à privilégier : visibles sous une région cochée, résumé tenu à jour.
    var refines = Array.prototype.slice.call(form.querySelectorAll('[data-affiner]'));
    function syncRefine(block) {
        var region = form.querySelector('input[name="regions[]"][value="' + block.getAttribute('data-affiner') + '"]');
        block.hidden = !(region && region.checked);
        var names = Array.prototype.map.call(block.querySelectorAll('input[name="subdivisions[]"]:checked'), function (i) { return i.getAttribute('data-nom'); });
        block.querySelector('[data-affiner-resume]').textContent = names.length === 0 ? 'Toute la région · préciser des départements' : 'En priorité : ' + names.join(', ');
    }
    refines.forEach(syncRefine);
    form.addEventListener('change', function (e) {
        if (e.target.name !== 'regions[]' && e.target.name !== 'subdivisions[]') return;
        refines.forEach(function (block) { if (block.contains(e.target) || block.getAttribute('data-affiner') === e.target.value) syncRefine(block); });
    });

    // Liste des médias : seulement dans le centre de préférences.
    var mediaList = document.getElementById('media-list');
    var rows = mediaList ? Array.prototype.slice.call(mediaList.querySelectorAll('[data-media]')) : [];
    var filter = document.getElementById('media-filter');
    var count = document.getElementById('media-count');
    var showAll = document.getElementById('media-all');
    var all = false;
    function syncMedia() {
        var themes = Array.prototype.map.call(form.querySelectorAll('input[name="themes[]"]:checked'), function (i) { return i.value; });
        var regions = Array.prototype.map.call(form.querySelectorAll('input[name="regions[]"]:checked'), function (i) { return i.value; });
        var zones = Array.prototype.map.call(form.querySelectorAll('input[name="subdivisions[]"]:checked'), function (i) { return i.value; });
        var text = (filter.value || '').trim().toLowerCase();
        var shown = 0;
        rows.forEach(function (row) {
            var rowThemes = row.getAttribute('data-themes').split(' ');
            var rowZones = (row.getAttribute('data-zones') || '').split(' ');
            var inScope = all || (themes.length === 0 && regions.length === 0 && zones.length === 0)
                || themes.some(function (t) { return rowThemes.indexOf(t) !== -1; })
                || regions.indexOf(row.getAttribute('data-region')) !== -1
                || zones.some(function (z) { return rowZones.indexOf(z) !== -1; });
            var changed = !row.querySelector('input[value="included"]').checked;
            var visible = (inScope || changed) && (text === '' || row.getAttribute('data-name').indexOf(text) !== -1);
            row.hidden = !visible;
            if (visible) shown++;
        });
        var scope = all || (themes.length === 0 && regions.length === 0 && zones.length === 0) ? '' : ' dans vos thèmes et vos zones';
        count.textContent = shown === 0 ? 'Aucun média' + scope : shown + (shown > 1 ? ' médias' : ' média') + scope;
        showAll.hidden = all;
    }

    if (filter && count && showAll) {
        form.addEventListener('change', function (e) {
            if (e.target.name === 'themes[]' || e.target.name === 'regions[]' || e.target.name === 'subdivisions[]') syncMedia();
        });
        filter.addEventListener('input', syncMedia);
        showAll.addEventListener('click', function () { all = true; syncMedia(); filter.focus(); });
        syncMedia();
    }

    var summary = document.getElementById('summary');
    if (summary) summary.focus();
})();
</script>
