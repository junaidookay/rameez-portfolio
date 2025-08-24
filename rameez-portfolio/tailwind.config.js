/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    './*.{php,html}',
    './**/*.{php,html}',
    './**/*.{js,jsx,ts,tsx}',
    '!./node_modules/**/*',
    '!./vendor/**/*',
    '!./**/*.min.js'
  ],
  theme: {
    extend: {
      colors: {
        bg: '#ffffff',
        fg: '#0a0a0a',
        accent: '#6ccff6',
        indigo: '#3544b0',
        purple: '#956ae0',
        cyan: '#72cce6',
        ink: '#242424',
        muted: '#f2f2f3',
        light: '#ffffff',
        dark: '#0d0d0d'
      },
      fontFamily: {
        display: ['"Larsseit"', 'Degular', 'Inter', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'Helvetica', 'Arial', 'Noto Sans', 'Apple Color Emoji', 'Segoe UI Emoji'],
        sans: ['Inter', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'Helvetica', 'Arial', 'Noto Sans', 'Apple Color Emoji', 'Segoe UI Emoji']
      },
      spacing: {
        's-4': '4px',
        's-8': '8px',
        's-9': '9px',
        's-10': '10px',
        's-25': '25px',
        's-29': '29px',
        's-69': '69px'
      },
      borderRadius: {
        'xl20': '20px',
        'xl37': '37px',
        'xl50': '50px'
      },
      boxShadow: {
        'elev-1': '0 0 2px rgba(0,0,0,0.04)',
        'elev-2': '0 0 4px rgba(0,0,0,0.25)',
        'elev-3': '0 0 3px rgba(0,0,0,0.25)',
        'brand-offset': '-5px 5px 0 #3544b0'
      },
      maxWidth: {
        'container': '1200px'
      }
    }
  },
  plugins: []
};