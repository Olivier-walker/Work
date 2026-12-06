<script>
(function () {
    // Contrat à durée indéterminée : on masque la date de fin ; contrat à durée déterminée : elle est obligatoire.
    document.querySelectorAll('select[name="contract_type_id"]').forEach(function (select) {
        var form = select.closest('form'), end = form && form.querySelector('input[name="end_date"]');
        if (!end) return;
        var box = end.closest('div[class*="col-"]');
        function sync() {
            var opt = select.options[select.selectedIndex], fixed = opt && opt.getAttribute('data-fixed') === '1';
            box.style.display = fixed || !select.value ? '' : 'none';
            end.required = !!fixed;
            if (!fixed) end.value = '';
        }
        select.addEventListener('change', sync); sync();
    });
})();
</script>
