/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{vue,ts}'],
  theme: {
    extend: {
      colors: {
        // Hijau utama Jaya Mulya (tombol, tab aktif, harga)
        brand: { 50: '#EEF8F0', 100: '#D6EEDB', 500: '#2E8B46', 600: '#17692B', 700: '#0F4F20', 800: '#0B3D1A' },
        // Merah kanopi toko (aksen: badge, garis kanopi, promo)
        awning: { 50: '#FDECEC', 100: '#FAD2D2', 500: '#D92B2B', 600: '#B91F1F' },
        sun: { 50: '#FFF6DB', 500: '#FDB515', 700: '#8A5A00' },
        leaf: { 50: '#F1F8E6', 500: '#5FA316' },
        cream: '#FFF9EC',
      },
      fontFamily: {
        display: ['"Baloo 2"', 'ui-rounded', 'system-ui', 'sans-serif'],
        sans: ['Nunito', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
      },
    },
  },
  plugins: [],
}
