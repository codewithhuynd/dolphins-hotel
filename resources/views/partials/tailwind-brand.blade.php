<script src="https://cdn.tailwindcss.com"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: {
                    serif: ['Lora', '"Times New Roman"', 'serif'],
                    sans: ['"Be Vietnam Pro"', 'system-ui', 'sans-serif'],
                },
                colors: {
                    ivory: '#F9F7F2',
                    sand: '#EEF1EC',
                    line: '#E3E2DC',
                    charcoal: '#23272E',
                    muted: '#5A626E',
                    navy: { DEFAULT: '#1C3557', dark: '#142844', soft: '#E4EAF2' },
                    sage: { DEFAULT: '#8FA89A', soft: '#E6EDE8' },
                    gold: {
                        DEFAULT: '#D4BC8A', dark: '#C9AE76', soft: '#F5EEDF', text: '#856830',
                        50: '#FBF6EC', 100: '#F5EEDF', 200: '#EBDCBC', 300: '#DFC99D', 400: '#D4BC8A',
                        500: '#C3A46A', 600: '#A88748', 700: '#856830', 800: '#6B5326', 900: '#4F3D1C',
                    },
                    ok: { DEFAULT: '#1F6B3A', soft: '#E3F1E7', line: '#CDE5D4' },
                    wait: { DEFAULT: '#7A5A12', soft: '#FBF0D9' },
                },
            },
        },
    };
</script>
@include('partials.fonts')
