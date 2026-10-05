{{-- Shared <head> assets for the public site (landing, sign-up, sign-in). No build step needed. --}}
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="{{ asset('favicon.ico') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com?plugins=forms"></script>
<script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: {
                    sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    display: ['"Space Grotesk"', 'Inter', 'sans-serif'],
                },
                colors: {
                    brand: { 50: '#eff6ff', 100: '#dbeafe', 300: '#93c5fd', 400: '#60a5fa', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8' },
                    mpesa: '#22c55e',
                },
            },
        },
    };
</script>
<script src="https://unpkg.com/lucide@0.469.0/dist/umd/lucide.min.js" defer></script>
<style>
    html { scroll-behavior: smooth; }
    body { background: #05070d; }

    /* Animated aurora background used by the hero and auth pages */
    .aurora { position: absolute; inset: 0; overflow: hidden; pointer-events: none; }
    .aurora span {
        position: absolute; border-radius: 9999px; filter: blur(90px); opacity: .55;
        animation: drift 18s ease-in-out infinite alternate;
    }
    .aurora span:nth-child(1) { width: 46vw; height: 46vw; left: -10vw; top: -14vw; background: #2563eb; }
    .aurora span:nth-child(2) { width: 38vw; height: 38vw; right: -8vw; top: 4vw; background: #7c3aed; animation-delay: -6s; }
    .aurora span:nth-child(3) { width: 34vw; height: 34vw; left: 30vw; bottom: -18vw; background: #0ea5e9; animation-delay: -12s; opacity: .35; }
    @keyframes drift {
        0% { transform: translate3d(0, 0, 0) scale(1); }
        50% { transform: translate3d(4vw, 3vw, 0) scale(1.08); }
        100% { transform: translate3d(-3vw, 5vw, 0) scale(.95); }
    }
    .grid-fade {
        position: absolute; inset: 0; pointer-events: none;
        background-image: linear-gradient(rgba(255,255,255,.05) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.05) 1px, transparent 1px);
        background-size: 56px 56px;
        mask-image: radial-gradient(ellipse at center, black 30%, transparent 75%);
        -webkit-mask-image: radial-gradient(ellipse at center, black 30%, transparent 75%);
    }

    /* Cards */
    .glass { background: linear-gradient(180deg, rgba(255,255,255,.06), rgba(255,255,255,.02)); border: 1px solid rgba(255,255,255,.08); backdrop-filter: blur(12px); }
    .card-hover { transition: transform .35s cubic-bezier(.2,.8,.2,1), border-color .35s, box-shadow .35s; }
    .card-hover:hover { transform: translateY(-6px); border-color: rgba(96,165,250,.45); box-shadow: 0 24px 60px -24px rgba(37,99,235,.55); }

    /* Scroll reveal */
    .reveal { opacity: 0; transform: translateY(28px); transition: opacity .8s ease, transform .8s cubic-bezier(.2,.8,.2,1); }
    .reveal.is-visible { opacity: 1; transform: none; }
    .reveal-delay-1 { transition-delay: .08s; } .reveal-delay-2 { transition-delay: .16s; } .reveal-delay-3 { transition-delay: .24s; }

    .float-slow { animation: float 7s ease-in-out infinite; }
    @keyframes float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-12px); } }

    .text-gradient { background: linear-gradient(120deg, #fff 10%, #93c5fd 45%, #c4b5fd 80%); -webkit-background-clip: text; background-clip: text; color: transparent; }

    @media (prefers-reduced-motion: reduce) {
        .aurora span, .float-slow { animation: none; }
        .reveal { opacity: 1; transform: none; transition: none; }
        html { scroll-behavior: auto; }
    }
</style>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        window.lucide?.createIcons();

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12 });

        document.querySelectorAll('.reveal').forEach((el) => observer.observe(el));
    });
    window.addEventListener('load', () => window.lucide?.createIcons());
</script>
