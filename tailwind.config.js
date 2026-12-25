import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

/** @type {import('tailwindcss').Config} */
export default {
    // Use class strategy for dark mode so it's deterministic and controlled by a `.dark` class
    // (prevents automatic OS/browser 'prefers-color-scheme' from flipping dark styles)
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './vendor/livewire/livewire/src/Features/SupportPagination/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'sans-serif', ...defaultTheme.fontFamily.sans],
                // Paket E: halaman program + checkout Desain D memakai Plus Jakarta Sans (dimuat hanya di layout program).
                jakarta: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
            },
            colors: {
                primary: '#8C1C1C',
                // primary: '#2F73F2',
                secondary: '#102C46',
                // Paket E (Desain D): warna halaman program dan checkout. primary/secondary tetap milik LMS.
                cta: { DEFAULT: '#CD4400', dark: '#B33B00' },
                'primary-dark': '#6E1414',
                'primary-tint': '#F9E3E3',
                ink: '#070D1B',
                body: '#263347',
                muted: '#596474',
                line: '#D8DEE5',
                'soft-gray': '#F3F5F7',
                'soft-rose': '#FDEDF0',
                'soft-rose-2': '#FEF0F2',
                'soft-blue': '#E5EDF5',
                'rose-line': '#EAC2CB',
                'electric-aqua': '#46C4FF',
                'light-yellow': '#FFE15A',
                'aquamarine': '#7DF9C2',
                'midnight-navy': '#102D47',
                'slate-blue': '#547593',
                'darkmode': '#011120',
                maroon: {
                    50: '#fef8f6',
                    100: '#fde8e3',
                    200: '#fbd7cc',
                    300: '#f8b8ab',
                    400: '#f39179',
                    500: '#ed5d3a',
                    600: '#c9361f',
                    700: '#a0143a',
                    800: '#800020',
                    900: '#5c0017',
                    950: '#3d000f',
                },
                cream: {
                    50: '#fefbf6',
                    100: '#fef5ed',
                },
            },
            fontSize: {
                base: ['18px', { lineHeight: '1.875rem', letterSpacing: '0.025em' }],
                lg: ['20px', { lineHeight: '1.875rem', letterSpacing: '0.025em' }],
                xl: ['24px', { lineHeight: '1.875rem', letterSpacing: '0.025em' }],
                '2xl': ['28px', { lineHeight: '2rem', letterSpacing: '0.025em' }],
                '3xl': ['32px', { lineHeight: '2.25rem', letterSpacing: '0.025em' }],
                '4xl': ['40px', { lineHeight: '2.75rem', letterSpacing: '0.025em' }],
                '5xl': ['48px', { lineHeight: '3rem', letterSpacing: '0.025em' }],
            },
            letterSpacing: {
                wide: '0.025em',
            },
            lineHeight: {
                loose: '1.875',
            },
            minHeight: {
                touch: '44px',
            },
            minWidth: {
                touch: '44px',
            },
        },
    },

    plugins: [forms, typography],
};
