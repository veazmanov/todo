import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
    ],
    theme: {
        extend: {
            colors: {
                stone: {
                    50: 'var(--paper-card)',
                    100: 'var(--chip)',
                    200: 'var(--line)',
                    500: 'var(--ink-soft)',
                    600: 'var(--secondary)',
                    700: 'var(--accent)',
                },
                amber: { 50: 'var(--highlight)', 200: 'var(--highlight-line)' },
                red: { 700: 'var(--error-red)' },
            },
        },
    },
    plugins: [forms],
};
