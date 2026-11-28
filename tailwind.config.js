import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            colors: {
                // Conserva las clases existentes y les aplica el acento de IGNOTO.
                amber: {
                    50: '#fbfcee', 100: '#f5f2e4', 200: '#d6beea', 300: '#c5a9d9',
                    400: '#d6beea', 500: '#715587', 600: '#715587', 700: '#654776',
                    800: '#50385e', 900: '#492f55', 950: '#37233f',
                },
            },
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
