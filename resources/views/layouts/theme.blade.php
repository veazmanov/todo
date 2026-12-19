{{-- Resolve the theme before loading styles to avoid a light flash on navigation. --}}
<script>
    (() => {
        const key = 'todo.appearance';
        const system = window.matchMedia('(prefers-color-scheme: dark)');
        let preference = 'system';

        function apply(value) {
            preference = ['light', 'dark'].includes(value) ? value : 'system';
            const dark = preference === 'dark' || (preference === 'system' && system.matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            document.querySelectorAll('[name="appearance"]').forEach(input => {
                input.checked = input.value === preference;
            });
        }

        try {
            preference = localStorage.getItem(key);
        } catch {
            // Browser settings may disable storage.
        }
        apply(preference);
        document.addEventListener('DOMContentLoaded', () => apply(preference));
        system.addEventListener('change', () => apply(preference));
        window.addEventListener('storage', event => {
            if (event.key === key || event.key === null) apply(event.newValue);
        });
        document.addEventListener('change', event => {
            if (!event.target.matches('input[name="appearance"]')) return;
            apply(event.target.value);
            try {
                localStorage.setItem(key, preference);
            } catch {
                // Keep the choice for the current page.
            }
        });
    })();
</script>
