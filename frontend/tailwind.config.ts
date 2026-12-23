import type { Config } from 'tailwindcss'

export default {
  content: [
    './index.html',
    './src/**/*.{vue,js,ts,jsx,tsx}',
  ],
  theme: {
    extend: {
      colors: {
        surface: {
          canvas: 'var(--of-bg-canvas)',
          card: 'var(--of-bg-surface)',
          subtle: 'var(--of-bg-subtle)',
        },
        line: {
          DEFAULT: 'var(--of-border-default)',
          strong: 'var(--of-border-strong)',
        },
        ink: {
          primary: 'var(--of-text-primary)',
          secondary: 'var(--of-text-secondary)',
          muted: 'var(--of-text-muted)',
        },
        primary: {
          50: '#eff6ff',
          100: '#dbeafe',
          200: '#bfdbfe',
          300: '#93c5fd',
          400: '#60a5fa',
          500: '#3b82f6',
          600: '#2563eb',
          700: '#1d4ed8',
          800: '#1e40af',
          900: '#1e3a8a',
        },
      },
      fontFamily: {
        sans: ['Vazirmatn', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
    },
  },
  plugins: [],
} satisfies Config
