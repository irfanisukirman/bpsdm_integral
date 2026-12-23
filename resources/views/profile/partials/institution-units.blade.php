@php
    $unitChoices = \App\Models\InstitutionUnit::ordered()->map(fn ($unit) => $unit->only(['id','institution_id','parent_id','name','is_active']))->values();
@endphp
<div class="mt-3" data-institution-unit-picker hidden>
    <input type="hidden" name="institution_unit_id" value="{{ old('institution_unit_id', $user->institution_unit_id) }}">
    <div data-unit-levels></div>
    <small class="text-muted">Lengkapi unit kerja dan seluruh subunit yang tersedia.</small>
</div>
<script>
    (() => {
        const picker = document.currentScript.previousElementSibling;
        const root = picker.parentElement.querySelector('[name="institution_id"]');
        const scope = picker.closest('[data-profile-institution]')?.querySelector('[name="institution_scope"]');
        const hidden = picker.querySelector('input');
        const levels = picker.querySelector('[data-unit-levels]');
        const units = @js($unitChoices);
        const initial = units.find(unit => String(unit.id) === hidden.value);
        const savedPath = [];
        let ancestor = initial;
        while (ancestor) {
            savedPath.unshift(ancestor.id);
            ancestor = units.find(unit => unit.id === ancestor.parent_id);
        }

        function render(path = []) {
            levels.replaceChildren();
            hidden.value = '';
            hidden.disabled = !!scope && scope.value !== 'province';
            picker.hidden = true;
            if (hidden.disabled || !root.value) return;
            let parent = null;
            let depth = 0;
            while (true) {
                const options = units.filter(unit => String(unit.institution_id) === root.value
                    && unit.parent_id === parent && (unit.is_active || savedPath.includes(unit.id)));
                if (!options.length) break;
                picker.hidden = false;
                const label = document.createElement('label');
                label.className = 'form-label mt-2';
                label.textContent = depth === 0 ? 'Unit Kerja' : 'Subunit Kerja';
                const select = document.createElement('select');
                select.className = 'form-select';
                select.required = options.some(unit => unit.is_active);
                if (select.required) {
                    const star = document.createElement('span');
                    star.className = 'required-star text-danger';
                    star.textContent = ' *';
                    label.appendChild(star);
                }
                label.htmlFor = select.id = 'institutionUnitLevel' + depth;
                select.add(new Option(depth === 0 ? '-- Pilih Unit Kerja --' : '-- Pilih Subunit Kerja --', ''));
                for (const unit of options) {
                    select.add(new Option(unit.name + (unit.is_active ? '' : ' (nonaktif)'), unit.id));
                }
                const chosen = options.find(unit => unit.id === path[depth]);
                select.value = chosen ? String(chosen.id) : '';
                const currentDepth = depth;
                select.addEventListener('change', () => {
                    const nextPath = path.slice(0, currentDepth);
                    if (select.value) nextPath.push(Number(select.value));
                    render(nextPath);
                    levels.querySelectorAll('select')[currentDepth]?.focus();
                });
                levels.append(label, select);
                if (!chosen) break;
                hidden.value = String(chosen.id);
                parent = chosen.id;
                depth++;
            }
        }

        root.addEventListener('change', () => render());
        scope?.addEventListener('change', () => {
            if (scope.value === 'province') render(savedPath);
            else render();
        });
        render(savedPath);
    })();
</script>
