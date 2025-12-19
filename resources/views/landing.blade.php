<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vecna ERP | The Future of Business Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Outfit:wght@400;500;600;700;800;900&family=Space+Grotesk:wght@500;600;700&display=swap"
        rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.js"></script>
    <style>
        :root {
            --primary: #3b82f6;
            --primary-dark: #2563eb;
            --secondary: #8b5cf6;
            --accent: #ec4899;
            --bg: #0a0a0a;
            --surface: #111111;
            --surface-light: #1a1a1a;
            --border: rgba(255, 255, 255, 0.1);
            --text-main: #ffffff;
            --text-muted: rgba(255, 255, 255, 0.7);
            --text-dim: rgba(255, 255, 255, 0.5);
            --shadow: rgba(0, 0, 0, 0.3);
            --shadow-light: rgba(0, 0, 0, 0.1);
            --gradient-1: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --gradient-2: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --gradient-3: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            --gradient-4: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #000000;
            color: var(--text-main);
            line-height: 1.6;
            overflow-x: hidden;
            position: relative;
            min-height: 100vh;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 20%, rgba(59, 130, 246, 0.4) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(139, 92, 246, 0.3) 0%, transparent 50%),
                radial-gradient(circle at 40% 60%, rgba(236, 72, 153, 0.2) 0%, transparent 50%),
                linear-gradient(45deg, transparent 48%, rgba(59, 130, 246, 0.1) 49%, rgba(59, 130, 246, 0.1) 51%, transparent 52%),
                linear-gradient(-45deg, transparent 48%, rgba(139, 92, 246, 0.1) 49%, rgba(139, 92, 246, 0.1) 51%, transparent 52%);
            z-index: -2;
            animation: backgroundPulse 15s ease-in-out infinite;
        }

        @keyframes backgroundPulse {
            0%, 100% { opacity: 0.8; transform: scale(1); }
            50% { opacity: 1; transform: scale(1.05); }
        }

        body::after {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: 
                radial-gradient(circle at 25% 25%, rgba(255, 255, 255, 0.1) 1px, transparent 1px),
                radial-gradient(circle at 75% 75%, rgba(255, 255, 255, 0.1) 1px, transparent 1px);
            background-size: 80px 80px, 60px 60px;
            z-index: -1;
            opacity: 0.3;
            animation: gridMove 20s linear infinite;
        }

        @keyframes gridMove {
            0% { transform: translate(0, 0); }
            100% { transform: translate(80px, 60px); }
        }

        h1, h2, h3, .heading-font {
            font-family: 'Space Grotesk', sans-serif;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        /* Premium Navigation */
        nav {
            height: 5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
            background: rgba(10, 10, 10, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
        }

        nav.scrolled {
            background: rgba(10, 10, 10, 0.98);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            border-bottom: 1px solid rgba(59, 130, 246, 0.3);
        }

        .logo {
            font-size: 1.75rem;
            font-weight: 900;
            background: linear-gradient(135deg, var(--primary), var(--secondary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-decoration: none;
            letter-spacing: -0.02em;
            transition: all 0.3s ease;
        }

        .logo:hover {
            transform: scale(1.05);
        }

        .nav-links {
            display: flex;
            gap: 2.5rem;
            align-items: center;
        }

        .nav-links a {
            text-decoration: none;
            color: #ffffff;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
            font-size: 1rem;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
        }

        .nav-links a:hover {
            color: var(--primary);
            text-shadow: 0 0 10px rgba(59, 130, 246, 0.5);
        }

        .nav-links a::after {
            content: '';
            position: absolute;
            bottom: -8px;
            left: 0;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            transition: width 0.3s ease;
            border-radius: 2px;
            box-shadow: 0 0 10px rgba(59, 130, 246, 0.3);
        }

        .nav-links a:hover::after {
            width: 100%;
        }

        .btn {
            padding: 0.875rem 2rem;
            border-radius: 0.75rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.1) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.6s ease;
        }

        .btn-hero {
            padding: 1rem 2.5rem;
            font-size: 1.125rem;
            font-weight: 600;
            border-radius: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            backdrop-filter: blur(10px);
        }

        .btn-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.1) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.6s ease;
        }

        .btn-hero:hover::before {
            transform: translateX(100%);
        }

        .btn-primary.btn-hero {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            box-shadow: 0 20px 40px rgba(59, 130, 246, 0.4), 0 8px 25px rgba(59, 130, 246, 0.3), 0 0 0 1px rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.3);
            position: relative;
            overflow: hidden;
        }

        .btn-primary.btn-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.2) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.8s ease;
        }

        .btn-primary.btn-hero:hover::before {
            transform: translateX(100%);
        }

        .btn-primary.btn-hero:hover {
            transform: translateY(-5px) scale(1.03);
            box-shadow: 0 25px 50px rgba(59, 130, 246, 0.5), 0 15px 35px rgba(59, 130, 246, 0.4), 0 0 0 1px rgba(255, 255, 255, 0.2);
            background: linear-gradient(135deg, var(--primary-dark), var(--primary));
        }

        .btn-secondary.btn-hero {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2), 0 8px 25px rgba(0, 0, 0, 0.1), 0 0 0 1px rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(20px);
            position: relative;
            overflow: hidden;
        }

        .btn-secondary.btn-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.1) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.8s ease;
        }

        .btn-secondary.btn-hero:hover::before {
            transform: translateX(100%);
        }

        .btn-secondary.btn-hero:hover {
            transform: translateY(-5px) scale(1.03);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3), 0 15px 35px rgba(0, 0, 0, 0.2), 0 0 0 1px rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.15);
        }

        /* Premium Floating Elements */
        .floating-elements {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
        }

        .floating-element {
            position: absolute;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), rgba(139, 92, 246, 0.15));
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 15px 35px rgba(59, 130, 246, 0.2), 0 5px 15px rgba(59, 130, 246, 0.1);
        }

        .floating-element:nth-child(1) {
            width: 180px;
            height: 180px;
            top: 15%;
            left: 8%;
            animation: premiumFloat1 20s ease-in-out infinite;
        }

        .floating-element:nth-child(2) {
            width: 120px;
            height: 120px;
            top: 65%;
            right: 12%;
            animation: premiumFloat2 25s ease-in-out infinite;
        }

        .floating-element:nth-child(3) {
            width: 200px;
            height: 200px;
            bottom: 15%;
            left: 18%;
            animation: premiumFloat3 30s ease-in-out infinite;
        }

        .floating-element:nth-child(4) {
            width: 80px;
            height: 80px;
            top: 35%;
            right: 25%;
            animation: premiumFloat4 18s ease-in-out infinite;
        }

        @keyframes premiumFloat1 {
            0%, 100% { transform: translateY(0) translateX(0) rotate(0deg) scale(1); opacity: 0.8; }
            25% { transform: translateY(-30px) translateX(15px) rotate(90deg) scale(1.1); opacity: 0.9; }
            50% { transform: translateY(20px) translateX(-10px) rotate(180deg) scale(0.95); opacity: 0.7; }
            75% { transform: translateY(-15px) translateX(20px) rotate(270deg) scale(1.05); opacity: 0.85; }
        }

        @keyframes premiumFloat2 {
            0%, 100% { transform: translateX(0) translateY(0) rotate(0deg) scale(1); opacity: 0.7; }
            20% { transform: translateX(25px) translateY(-20px) rotate(72deg) scale(1.15); opacity: 0.9; }
            40% { transform: translateX(-15px) translateY(25px) rotate(144deg) scale(0.9); opacity: 0.6; }
            60% { transform: translateX(30px) translateY(15px) rotate(216deg) scale(1.1); opacity: 0.8; }
            80% { transform: translateX(-20px) translateY(-25px) rotate(288deg) scale(0.95); opacity: 0.75; }
        }

        @keyframes premiumFloat3 {
            0%, 100% { transform: scale(1) rotate(0deg) translateY(0); opacity: 0.6; }
            33% { transform: scale(1.2) rotate(120deg) translateY(-20px); opacity: 0.8; }
            66% { transform: scale(0.9) rotate(240deg) translateY(15px); opacity: 0.7; }
        }

        @keyframes premiumFloat4 {
            0%, 100% { transform: translateY(0) translateX(0) rotate(0deg); opacity: 0.9; }
            50% { transform: translateY(-40px) translateX(30px) rotate(180deg); opacity: 0.6; }
        }

        /* Enhanced Hero Section */
        .hero {
            padding: 14rem 0 10rem;
            text-align: center;
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: 
                radial-gradient(circle at 20% 30%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
                radial-gradient(circle at 80% 70%, rgba(139, 92, 246, 0.12) 0%, transparent 50%),
                radial-gradient(circle at 40% 80%, rgba(236, 72, 153, 0.08) 0%, transparent 50%),
                linear-gradient(135deg, 
                    rgba(10, 10, 10, 0.98) 0%, 
                    rgba(15, 15, 15, 0.95) 25%, 
                    rgba(20, 20, 20, 0.92) 50%, 
                    rgba(15, 15, 15, 0.95) 75%, 
                    rgba(10, 10, 10, 0.98) 100%);
            border-radius: 0 0 4rem 4rem;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 1600px;
            height: 1600px;
            background: 
                radial-gradient(circle at 25% 35%, rgba(59, 130, 246, 0.3) 0%, transparent 45%),
                radial-gradient(circle at 75% 65%, rgba(139, 92, 246, 0.25) 0%, transparent 45%),
                radial-gradient(circle at 50% 50%, rgba(236, 72, 153, 0.18) 0%, transparent 55%),
                radial-gradient(circle at 30% 70%, rgba(59, 130, 246, 0.12) 0%, transparent 40%),
                radial-gradient(circle at 70% 30%, rgba(139, 92, 246, 0.1) 0%, transparent 40%);
            z-index: -1;
            animation: premiumHeroFloat 30s ease-in-out infinite;
        }

        @keyframes premiumHeroFloat {
            0%, 100% { transform: translate(-50%, -50%) rotate(0deg) scale(1); opacity: 0.8; }
            20% { transform: translate(-48%, -52%) rotate(1deg) scale(1.08); opacity: 0.9; }
            40% { transform: translate(-52%, -48%) rotate(-1deg) scale(1.05); opacity: 0.85; }
            60% { transform: translate(-48%, -50%) rotate(0.5deg) scale(1.06); opacity: 0.88; }
            80% { transform: translate(-51%, -49%) rotate(-0.5deg) scale(1.04); opacity: 0.82; }
        }

        .hero::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                linear-gradient(45deg, transparent 48%, rgba(59, 130, 246, 0.05) 49%, rgba(59, 130, 246, 0.05) 51%, transparent 52%),
                linear-gradient(-45deg, transparent 48%, rgba(139, 92, 246, 0.05) 49%, rgba(139, 92, 246, 0.05) 51%, transparent 52%);
            background-size: 100px 100px, 80px 80px;
            z-index: -1;
            opacity: 0.4;
            animation: premiumGrid 30s linear infinite;
        }

        @keyframes premiumGrid {
            0% { transform: translate(0, 0) rotate(0deg); }
            100% { transform: translate(100px, 80px) rotate(360deg); }
        }

        .hero-badge {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.4), rgba(139, 92, 246, 0.3));
            color: #ffffff;
            padding: 1.25rem 3.5rem;
            border-radius: 3rem;
            font-size: 0.95rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.18em;
            margin-bottom: 3.5rem;
            display: inline-block;
            border: 2px solid rgba(59, 130, 246, 0.6);
            backdrop-filter: blur(25px);
            box-shadow: 
                0 25px 50px rgba(59, 130, 246, 0.4), 
                0 10px 30px rgba(139, 92, 246, 0.3),
                inset 0 1px 0 rgba(255, 255, 255, 0.2);
            position: relative;
            overflow: hidden;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
            animation: premiumBadgePulse 3s ease-in-out infinite;
        }

        .hero-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            animation: premiumShimmer 4s ease-in-out infinite;
        }

        @keyframes premiumShimmer {
            0% { left: -100%; }
            50%, 100% { left: 100%; }
        }

        @keyframes premiumBadgePulse {
            0%, 100% { transform: scale(1); box-shadow: 0 25px 50px rgba(59, 130, 246, 0.4), 0 10px 30px rgba(139, 92, 246, 0.3), inset 0 1px 0 rgba(255, 255, 255, 0.2); }
            50% { transform: scale(1.02); box-shadow: 0 30px 60px rgba(59, 130, 246, 0.5), 0 15px 40px rgba(139, 92, 246, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.3); }
        }

        @keyframes premiumTitleShimmer {
            0%, 100% { background-position: 0% 50%; transform: translateY(0); }
            25% { background-position: 100% 50%; transform: translateY(-2px); }
            50% { background-position: 200% 50%; transform: translateY(0); }
            75% { background-position: 100% 50%; transform: translateY(2px); }
        }

        .hero h1 {
            font-size: clamp(4rem, 8vw, 7rem);
            line-height: 1.02;
            margin-bottom: 3.5rem;
            letter-spacing: -0.04em;
            font-weight: 900;
            background: linear-gradient(135deg, 
                #ffffff 0%, 
                #f8fafc 15%, 
                #e2e8f0 30%, 
                #f1f5f9 45%, 
                #ffffff 60%,
                #f8fafc 75%,
                #e2e8f0 90%,
                #ffffff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            max-width: 1600px;
            margin-left: auto;
            margin-right: auto;
            text-shadow: 0 12px 60px rgba(59, 130, 246, 0.5);
            position: relative;
            filter: drop-shadow(0 6px 12px rgba(0, 0, 0, 0.5));
            animation: premiumTitleShimmer 4s ease-in-out infinite;
        }

        .hero h1::after {
            content: '';
            position: absolute;
            bottom: -15px;
            left: 50%;
            transform: translateX(-50%);
            width: 150px;
            height: 6px;
            background: linear-gradient(90deg, var(--primary), var(--secondary), var(--accent));
            border-radius: 3px;
            opacity: 0.9;
            box-shadow: 0 0 20px rgba(59, 130, 246, 0.5);
        }

        .hero p {
            font-size: 1.4rem;
            line-height: 1.7;
            margin-bottom: 4rem;
            color: rgba(255, 255, 255, 0.85);
            max-width: 900px;
            margin-left: auto;
            margin-right: auto;
            text-shadow: 0 4px 12px rgba(0, 0, 0, 0.4);
            font-weight: 400;
            letter-spacing: 0.02em;
        }

        .hero-actions {
            display: flex;
            gap: 1.5rem;
            justify-content: center;
            flex-wrap: wrap;
            margin-top: 3rem;
        }

        .hero-actions {
            display: flex;
            gap: 1.5rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-hero {
            padding: 1.25rem 3rem;
            font-size: 1.125rem;
            border-radius: 1rem;
        }

        /* Enhanced Features */
        .features {
            padding: 8rem 0;
            position: relative;
        }

        .features::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--border), transparent);
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 2.5rem;
            margin-top: 4rem;
        }

        .feature-card {
            background: linear-gradient(135deg, rgba(15, 15, 15, 0.95), rgba(20, 20, 20, 0.9));
            border: 1px solid rgba(255, 255, 255, 0.15);
            padding: 3rem;
            border-radius: 2rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(20px);
        }

        .feature-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, transparent, rgba(59, 130, 246, 0.05), transparent);
            opacity: 0;
            transition: opacity 0.4s ease;
        }

        .feature-card:hover::before {
            opacity: 1;
        }

        .feature-card:hover {
            border-color: var(--primary);
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(59, 130, 246, 0.15);
        }

        .feature-icon {
            width: 4.5rem;
            height: 4.5rem;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(139, 92, 246, 0.1));
            border-radius: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            margin-bottom: 2rem;
            font-size: 2rem;
            position: relative;
            z-index: 1;
            transition: all 0.3s ease;
        }

        .feature-card:hover .feature-icon {
            transform: scale(1.05);
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }

        .feature-card h3 {
            font-size: 1.75rem;
            margin-bottom: 1.25rem;
            font-weight: 700;
            position: relative;
            z-index: 1;
            color: #ffffff;
        }

        .feature-card p {
            color: rgba(255, 255, 255, 0.8);
            line-height: 1.7;
            position: relative;
            z-index: 1;
            font-size: 1.05rem;
        }

        /* Enhanced Pricing */
        .pricing-section {
            padding: 8rem 0;
            text-align: center;
            position: relative;
        }

        .pricing-grid {
            display: flex;
            justify-content: center;
            gap: 2.5rem;
            flex-wrap: wrap;
            margin-top: 4rem;
        }

        .pricing-card {
            background: linear-gradient(135deg, rgba(15, 15, 15, 0.95), rgba(20, 20, 20, 0.9));
            border: 1px solid rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(20px);
            padding: 3.5rem 2.5rem;
            border-radius: 2rem;
            width: 380px;
            display: flex;
            flex-direction: column;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
        }

        .pricing-card.popular {
            border-color: rgba(59, 130, 246, 0.4);
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(139, 92, 246, 0.08));
            transform: scale(1.05);
            box-shadow: 0 25px 50px rgba(59, 130, 246, 0.3), 0 15px 35px rgba(0, 0, 0, 0.2);
        }

        .pricing-card.popular::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary), var(--accent));
        }

        .pricing-card.popular::after {
            content: 'MOST POPULAR';
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 2rem;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.1em;
        }

        .pricing-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(59, 130, 246, 0.15);
            border-color: var(--primary);
        }

        .price {
            font-size: 3.5rem;
            font-weight: 900;
            font-family: 'Space Grotesk';
            margin: 2rem 0;
            background: linear-gradient(135deg, var(--text-main), var(--primary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .price span {
            font-size: 1.125rem;
            color: var(--text-muted);
            font-weight: 400;
        }

        .pricing-features {
            list-style: none;
            margin: 2.5rem 0;
            text-align: left;
            flex-grow: 1;
        }

        .pricing-features li {
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            color: var(--text-muted);
            font-size: 1rem;
        }

        .pricing-features i {
            color: var(--primary);
            font-size: 1.25rem;
        }

        /* Enhanced Footer */
        footer {
            padding: 6rem 0 3rem;
            border-top: 1px solid var(--border);
            margin-top: 8rem;
            text-align: center;
            position: relative;
        }

        .footer-logo {
            font-size: 2rem;
            font-weight: 900;
            background: linear-gradient(135deg, var(--primary), var(--secondary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-decoration: none;
            margin-bottom: 1.5rem;
            display: inline-block;
        }

        .copyright {
            color: var(--text-muted);
            font-size: 1rem;
            margin-top: 1rem;
        }

        /* Enhanced Mobile Responsiveness */
        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }

            .nav-links {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                background: rgba(10, 10, 10, 0.98);
                backdrop-filter: blur(20px);
                flex-direction: column;
                padding: 2rem;
                border-top: 1px solid rgba(59, 130, 246, 0.3);
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            }

            .nav-links.active {
                display: flex;
            }

            .mobile-menu-toggle {
                display: block;
            }

            .hero {
                padding: 6rem 0 4rem;
            }

            .hero h1 {
                font-size: clamp(2.5rem, 8vw, 3.5rem);
                line-height: 1.1;
            }

            .hero p {
                font-size: clamp(1.1rem, 4vw, 1.4rem);
                margin-bottom: 2rem;
            }

            .hero-actions {
                flex-direction: column;
                align-items: center;
                gap: 1rem;
            }

            .btn-hero {
                width: 100%;
                max-width: 300px;
                justify-content: center;
            }

            .feature-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .feature-card {
                padding: 2rem;
            }

            .pricing-grid {
                flex-direction: column;
                align-items: center;
            }

            .pricing-card {
                width: 100%;
                max-width: 400px;
            }

            .pricing-card.popular {
                transform: none;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 1rem;
            }

            .integration-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 1rem;
            }

            .integration-item {
                height: 100px;
                padding: 1.5rem;
            }

            .faq-section {
                padding: 4rem 0;
            }

            .faq-question {
                font-size: 1rem;
                padding: 1rem 1.5rem;
            }

            .faq-answer {
                padding: 0 1.5rem 1rem;
                font-size: 0.9rem;
            }
        }

        @media (max-width: 480px) {
            .hero-badge {
                padding: 0.75rem 1.5rem;
                font-size: 0.8rem;
            }

            .hero h1 {
                font-size: clamp(2rem, 10vw, 2.8rem);
            }

            .hero p {
                font-size: clamp(1rem, 5vw, 1.2rem);
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .integration-grid {
                grid-template-columns: 1fr;
            }

            .feature-icon {
                width: 3.5rem;
                height: 3.5rem;
                font-size: 1.5rem;
            }

            .feature-card h3 {
                font-size: 1.5rem;
            }

            .feature-card p {
                font-size: 0.95rem;
            }
        }

        /* Premium Stats Section */
        .stats-section {
            padding: 6rem 0;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.03), rgba(139, 92, 246, 0.02));
            border-radius: 2rem;
            margin: 4rem 0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            text-align: center;
        }

        .stat-card {
            padding: 2rem;
            background: linear-gradient(135deg, rgba(15, 15, 15, 0.95), rgba(20, 20, 20, 0.9));
            border-radius: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.15);
            transition: all 0.3s ease;
            backdrop-filter: blur(20px);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(59, 130, 246, 0.1);
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 900;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-family: 'Space Grotesk';
        }

        .stat-label {
            color: rgba(255, 255, 255, 0.8);
            font-size: 1rem;
            margin-top: 0.5rem;
            font-weight: 500;
        }

        /* Enhanced Integration Section */
        .integration-section {
            padding: 8rem 0;
            text-align: center;
        }

        .integration-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 2rem;
            margin-top: 4rem;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }

        .integration-item {
            padding: 2rem;
            background: linear-gradient(135deg, rgba(15, 15, 15, 0.95), rgba(20, 20, 20, 0.9));
            border-radius: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.15);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 120px;
            transition: all 0.3s ease;
            backdrop-filter: blur(20px);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }

        .integration-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(59, 130, 246, 0.15);
            border-color: var(--primary);
        }

        .integration-icon {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 1rem;
        }

        .integration-name {
            font-size: 0.875rem;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.9);
        }

        /* Enhanced FAQ Section */
        .faq-section {
            padding: 8rem 0;
            max-width: 800px;
            margin: 0 auto;
        }

        .faq-item {
            background: linear-gradient(135deg, rgba(15, 15, 15, 0.95), rgba(20, 20, 20, 0.9));
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 1.5rem;
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: all 0.3s ease;
            backdrop-filter: blur(20px);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }

        .faq-item:hover {
            box-shadow: 0 10px 30px rgba(59, 130, 246, 0.1);
        }

        .faq-question {
            padding: 1.5rem 2rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: #ffffff;
            font-size: 1.1rem;
        }

        .faq-answer {
            padding: 0 2rem 1.5rem;
            color: rgba(255, 255, 255, 0.8);
            display: none;
            line-height: 1.7;
            font-size: 1rem;
        }

        .faq-item.active .faq-answer {
            display: block;
        }

        .faq-icon {
            transition: transform 0.3s ease;
        }

        .faq-item.active .faq-icon {
            transform: rotate(180deg);
        }

        /* Premium Particle Effects */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: -1;
            overflow: hidden;
        }

        .particle {
            position: absolute;
            width: 2px;
            height: 2px;
            background: rgba(59, 130, 246, 0.8);
            border-radius: 50%;
            box-shadow: 0 0 10px rgba(59, 130, 246, 0.5);
            animation: particleFloat 20s linear infinite;
        }

        @keyframes particleFloat {
            0% {
                transform: translateY(100vh) translateX(0);
                opacity: 0;
            }
            10% {
                opacity: 1;
            }
            90% {
                opacity: 1;
            }
            100% {
                transform: translateY(-100vh) translateX(100px);
                opacity: 0;
            }
        }

        .particle:nth-child(odd) {
            background: rgba(139, 92, 246, 0.8);
            box-shadow: 0 0 10px rgba(139, 92, 246, 0.5);
            animation-duration: 25s;
        }

        .particle:nth-child(3n) {
            background: rgba(236, 72, 153, 0.8);
            box-shadow: 0 0 10px rgba(236, 72, 153, 0.5);
            animation-duration: 30s;
        }

        /* Enhanced Glow Effects */
        .glow-effect {
            position: relative;
            overflow: hidden;
        }

        .glow-effect::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.1) 0%, transparent 70%);
            animation: glowPulse 4s ease-in-out infinite;
            pointer-events: none;
        }

        @keyframes glowPulse {
            0%, 100% {
                transform: scale(0.8);
                opacity: 0.5;
            }
            50% {
                transform: scale(1.2);
                opacity: 1;
            }
        }

        /* Premium Loading Animation */
        .loading-pulse {
            animation: loadingPulse 2s ease-in-out infinite;
        }

        @keyframes loadingPulse {
            0%, 100% {
                opacity: 0.6;
                transform: scale(1);
            }
            50% {
                opacity: 1;
                transform: scale(1.05);
            }
        }

        /* Enhanced Text Gradient Animation */
        .gradient-text {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 25%, #f093fb 50%, #f5576c 75%, #667eea 100%);
            background-size: 400% 400%;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            animation: gradientShift 8s ease-in-out infinite;
        }

        @keyframes gradientShift {
            0%, 100% {
                background-position: 0% 50%;
            }
            50% {
                background-position: 100% 50%;
            }
        }

        /* Premium Border Animation */
        .border-animation {
            position: relative;
            overflow: hidden;
        }

        .border-animation::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(59, 130, 246, 0.4), transparent);
            animation: borderSlide 3s linear infinite;
        }

        @keyframes borderSlide {
            0% {
                left: -100%;
            }
            100% {
                left: 100%;
            }
        }

        /* Enhanced Micro-interactions */
        .btn {
            transform: translateY(0);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
        }

        .btn:active {
            transform: translateY(0);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        .feature-card {
            transform: translateY(0);
        }

        .feature-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 25px 50px rgba(59, 130, 246, 0.2);
        }

        .pricing-card {
            transform: translateY(0);
        }

        .pricing-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 30px 60px rgba(59, 130, 246, 0.25);
        }

        .stat-card {
            transform: translateY(0);
        }

        .stat-card:hover {
            transform: translateY(-6px) scale(1.05);
            box-shadow: 0 15px 40px rgba(59, 130, 246, 0.15);
        }

        .integration-item {
            transform: translateY(0);
        }

        .integration-item:hover {
            transform: translateY(-6px) rotate(2deg);
            box-shadow: 0 15px 40px rgba(59, 130, 246, 0.2);
        }

        .logo {
            transform: scale(1);
        }

        .logo:hover {
            transform: scale(1.05);
            filter: drop-shadow(0 0 20px rgba(59, 130, 246, 0.5));
        }

        .faq-item {
            transform: translateX(0);
        }

        .faq-item:hover {
            transform: translateX(5px);
            box-shadow: 0 15px 40px rgba(59, 130, 246, 0.15);
        }

        /* Enhanced Text Animations */
        h1, h2, h3 {
            transition: all 0.3s ease;
        }

        h1:hover, h2:hover, h3:hover {
            color: var(--primary);
            text-shadow: 0 0 20px rgba(59, 130, 246, 0.3);
        }

        /* Premium Loading States */
        .skeleton {
            background: linear-gradient(90deg, rgba(255, 255, 255, 0.1) 25%, rgba(255, 255, 255, 0.2) 50%, rgba(255, 255, 255, 0.1) 75%);
            background-size: 200% 100%;
            animation: loading 1.5s infinite;
        }

        @keyframes loading {
            0% {
                background-position: 200% 0;
            }
            100% {
                background-position: -200% 0;
            }
        }

        /* Enhanced Focus States */
        .btn:focus,
        .nav-links a:focus,
        .faq-question:focus {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }

        /* Smooth Scroll Behavior */
        html {
            scroll-behavior: smooth;
        }

        /* Enhanced Selection Colors */
        ::selection {
            background: rgba(59, 130, 246, 0.3);
            color: #ffffff;
        }

        ::-moz-selection {
            background: rgba(59, 130, 246, 0.3);
            color: #ffffff;
        }

        @media (max-width: 768px) {
            .mobile-menu-toggle {
                display: block;
            }

            .nav-links {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                background: rgba(255, 255, 255, 0.95);
                backdrop-filter: blur(20px);
                flex-direction: column;
                padding: 2rem;
                border-top: 1px solid var(--border);
            }

            .nav-links.active {
                display: flex;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .integration-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }
    </style>
</head>

<body>
    <!-- Premium Particle Effects -->
    <div class="particles" id="particles"></div>
    
    <!-- Premium Navigation -->
    <nav id="navbar">
        <div class="container" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
            <a href="/" class="logo">VECNA</a>
            <div class="nav-links">
                <a href="#features">Features</a>
                <a href="#stats">Stats</a>
                <a href="#integrations">Integrations</a>
                <a href="#pricing">Pricing</a>
                <a href="#testimonials">Testimonials</a>
                <a href="#faq">FAQ</a>
                <a href="/login" class="btn btn-primary">Login</a>
            </div>
            <button class="mobile-menu-toggle" id="mobileMenuToggle">
                <i data-lucide="menu"></i>
            </button>
        </div>
    </nav>

    <div class="container">
        <!-- Enhanced Hero Section -->
        <section class="hero" data-aos="fade-up">
            <div class="floating-elements">
                <div class="floating-element"></div>
                <div class="floating-element"></div>
                <div class="floating-element"></div>
                <div class="floating-element"></div>
            </div>
            <div class="hero-badge glow-effect">
                <i class="fas fa-rocket" style="margin-right: 0.5rem;"></i>
                ENTERPRISE READY
            </div>
            <h1 class="gradient-text">The Intelligent Operating System<br>for Your Entire Business.</h1>
            <p>From single shops to multi-branch empires. Manage inventory, POS, and financials in one unified cloud platform designed for modern growth.</p>
            <div class="hero-actions">
                <a href="/register" class="btn btn-primary btn-hero">
                    Get Started Today <i data-lucide="arrow-right" style="width: 1.25rem; height: 1.25rem;"></i>
                </a>
                <a href="#demo" class="btn btn-secondary btn-hero">
                    <i data-lucide="play-circle" style="width: 1.25rem; height: 1.25rem;"></i>
                    Watch Demo
                </a>
            </div>
        </section>

        <!-- Premium Stats Section -->
        <section id="stats" class="stats-section" data-aos="fade-up">
            <div class="text-center">
                <h2 style="font-size: 2.5rem; margin-bottom: 1.5rem; font-weight: 900;">Trusted by Industry Leaders</h2>
                <p style="color: var(--text-muted); font-size: 1.125rem; max-width: 600px; margin: 0 auto;">Join thousands of businesses scaling with Vecna ERP</p>
            </div>
            <div class="stats-grid" style="margin-top: 3rem;">
                <div class="stat-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="stat-number">10K+</div>
                    <div class="stat-label">Active Businesses</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="stat-number">50M+</div>
                    <div class="stat-label">Transactions Processed</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="300">
                    <div class="stat-number">99.9%</div>
                    <div class="stat-label">Uptime SLA</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="400">
                    <div class="stat-number">24/7</div>
                    <div class="stat-label">Premium Support</div>
                </div>
            </div>
        </section>

        <!-- Enhanced Features Section -->
        <section id="features" class="features">
            <div class="text-center" data-aos="fade-up">
                <div class="hero-badge" style="margin-bottom: 1rem;">
                    <i class="fas fa-star" style="margin-right: 0.5rem;"></i>
                    POWERFUL FEATURES
                </div>
                <h2 style="font-size: 3rem; margin-bottom: 1.5rem; font-weight: 900;">Everything You Need to Scale</h2>
                <p style="color: var(--text-muted); font-size: 1.25rem; max-width: 600px; margin: 0 auto;">Built for ambitious businesses that demand excellence in every operation.</p>
            </div>
            
            <div class="feature-grid">
                <div class="feature-card border-animation" data-aos="fade-up" data-aos-delay="100">
                    <div class="feature-icon">
                        <i data-lucide="layers"></i>
                    </div>
                    <h3>Multi-Branch Mastery</h3>
                    <p>Seamlessly manage several locations from a single dashboard. Real-time syncing ensures your data is always accurate across the globe.</p>
                </div>
                
                <div class="feature-card border-animation" data-aos="fade-up" data-aos-delay="200">
                    <div class="feature-icon">
                        <i data-lucide="zap"></i>
                    </div>
                    <h3>Lightning POS</h3>
                    <p>Process sales in seconds. Our terminal is optimized for speed and works on any device, from tablets to desktops.</p>
                </div>
                
                <div class="feature-card border-animation" data-aos="fade-up" data-aos-delay="300">
                    <div class="feature-icon">
                        <i data-lucide="bar-chart-3"></i>
                    </div>
                    <h3>Financial Insights</h3>
                    <p>Automated profit & loss statements, expense tracking, and deep sales analytics to power your business decisions.</p>
                </div>
                
                <div class="feature-card border-animation" data-aos="fade-up" data-aos-delay="400">
                    <div class="feature-icon">
                        <i data-lucide="package"></i>
                    </div>
                    <h3>Smart Inventory</h3>
                    <p>AI-powered stock management with automated reordering, low-stock alerts, and real-time inventory tracking.</p>
                </div>
                
                <div class="feature-card border-animation" data-aos="fade-up" data-aos-delay="500">
                    <div class="feature-icon">
                        <i data-lucide="users"></i>
                    </div>
                    <h3>Team Management</h3>
                    <p>Comprehensive HR tools including payroll, attendance tracking, and performance management.</p>
                </div>
                
                <div class="feature-card border-animation" data-aos="fade-up" data-aos-delay="600">
                    <div class="feature-icon">
                        <i data-lucide="shield-check"></i>
                    </div>
                    <h3>Enterprise Security</h3>
                    <p>Bank-level encryption, role-based access control, and compliance with international standards.</p>
                </div>
            </div>
        </section>

        <!-- Integration Section -->
        <section id="integrations" class="integration-section" data-aos="fade-up">
            <div class="text-center">
                <div class="hero-badge" style="margin-bottom: 1rem;">
                    <i class="fas fa-plug" style="margin-right: 0.5rem;"></i>
                    SEAMLESS INTEGRATIONS
                </div>
                <h2 style="font-size: 2.5rem; margin-bottom: 1.5rem; font-weight: 900;">Connects With Your Tools</h2>
                <p style="color: var(--text-muted); font-size: 1.125rem; max-width: 600px; margin: 0 auto;">Works perfectly with the software you already use</p>
            </div>
            
            <div class="integration-grid">
                <div class="integration-item" data-aos="fade-up" data-aos-delay="100">
                    <div class="integration-icon">
                        <i class="fab fa-stripe"></i>
                    </div>
                    <div class="integration-name">Stripe</div>
                </div>
                <div class="integration-item" data-aos="fade-up" data-aos-delay="200">
                    <div class="integration-icon">
                        <i class="fab fa-paypal"></i>
                    </div>
                    <div class="integration-name">PayPal</div>
                </div>
                <div class="integration-item" data-aos="fade-up" data-aos-delay="300">
                    <div class="integration-icon">
                        <i class="fab fa-google"></i>
                    </div>
                    <div class="integration-name">Google Workspace</div>
                </div>
                <div class="integration-item" data-aos="fade-up" data-aos-delay="400">
                    <div class="integration-icon">
                        <i class="fab fa-slack"></i>
                    </div>
                    <div class="integration-name">Slack</div>
                </div>
                <div class="integration-item" data-aos="fade-up" data-aos-delay="500">
                    <div class="integration-icon">
                        <i class="fab fa-microsoft"></i>
                    </div>
                    <div class="integration-name">Microsoft 365</div>
                </div>
                <div class="integration-item" data-aos="fade-up" data-aos-delay="600">
                    <div class="integration-icon">
                        <i class="fab fa-aws"></i>
                    </div>
                    <div class="integration-name">AWS</div>
                </div>
            </div>
        </section>

        <!-- Enhanced Pricing Section -->
        <section id="pricing" class="pricing-section">
            <div class="text-center" data-aos="fade-up">
                <div class="hero-badge" style="margin-bottom: 1rem;">
                    <i class="fas fa-tag" style="margin-right: 0.5rem;"></i>
                    TRANSPARENT PRICING
                </div>
                <h2 style="font-size: 3rem; margin-bottom: 1.5rem; font-weight: 900;">Scales With Your Success</h2>
                <p style="color: var(--text-muted); font-size: 1.25rem; max-width: 600px; margin: 0 auto;">Choose the perfect plan for your business size and ambitions. No hidden fees, no surprises.</p>
            </div>

            <!-- Pricing Toggle -->
            <div class="text-center" style="margin: 3rem 0;" data-aos="fade-up" data-aos-delay="100">
                <div class="pricing-toggle" style="display: inline-flex; background: rgba(59, 130, 246, 0.1); border-radius: 2rem; padding: 0.25rem;">
                    <button class="toggle-btn active" style="padding: 0.75rem 2rem; border: none; background: var(--primary); color: white; border-radius: 1.5rem; font-weight: 600; cursor: pointer; transition: all 0.3s ease;">Monthly</button>
                    <button class="toggle-btn" style="padding: 0.75rem 2rem; border: none; background: transparent; color: var(--text-main); border-radius: 1.5rem; font-weight: 600; cursor: pointer; transition: all 0.3s ease;">Annual (Save 20%)</button>
                </div>
            </div>

            <div class="pricing-grid">
                @foreach($plans as $plan)
                    <div class="pricing-card {{ $plan->name === 'Enterprise' ? 'popular' : '' }}" data-aos="fade-up" data-aos-delay="{{ $loop->index * 100 }}">
                        @if($plan->name === 'Enterprise')
                            <div class="plan-badge" style="background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white; padding: 0.5rem 1rem; border-radius: 2rem; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; margin-bottom: 1.5rem; text-align: center;">MOST POPULAR</div>
                        @endif
                        
                        <h4 class="heading-font" style="font-size: 1.5rem; color: var(--text-main); margin-bottom: 0.5rem; font-weight: 700;">
                            {{ $plan->name }}
                        </h4>
                        <p style="color: var(--text-muted); font-size: 0.875rem; margin-bottom: 2rem;">{{ $plan->description ?? 'Perfect for growing businesses' }}</p>
                        
                        <div class="price" style="margin-bottom: 2rem;">
                            <span class="currency" style="font-size: 1.5rem; color: var(--text-muted);">KSh</span>
                            <span class="amount" style="font-size: 3.5rem; font-weight: 900; font-family: 'Space Grotesk';">{{ number_format($plan->price) }}</span>
                            <span class="period" style="font-size: 1rem; color: var(--text-muted);">/month</span>
                        </div>

                        <div class="plan-specs" style="margin-bottom: 2rem; padding: 1.5rem 0; border-top: 1px solid var(--border); border-bottom: 1px solid var(--border);">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.75rem;">
                                <span style="color: var(--text-muted); font-size: 0.875rem;">Users</span>
                                <span style="font-weight: 600; color: var(--text-main);">{{ $plan->user_limit ?? 'Unlimited' }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.75rem;">
                                <span style="color: var(--text-muted); font-size: 0.875rem;">Storage</span>
                                <span style="font-weight: 600; color: var(--text-main);">{{ $plan->storage ?? '100GB' }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: var(--text-muted); font-size: 0.875rem;">Support</span>
                                <span style="font-weight: 600; color: var(--text-main);">{{ $plan->support ?? 'Email' }}</span>
                            </div>
                        </div>
                        
                        <ul class="pricing-features" style="margin-bottom: 2rem;">
                            @foreach($plan->features as $feature)
                                <li style="display: flex; align-items: center; margin-bottom: 1rem; color: var(--text-muted); font-size: 0.875rem;">
                                    <i data-lucide="check-circle-2" style="width: 1.25rem; height: 1.25rem; color: var(--primary); margin-right: 0.75rem; flex-shrink: 0;"></i>
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>

                        <div class="trust-badges" style="margin-bottom: 2rem; text-align: center;">
                            <div style="display: flex; justify-content: center; gap: 0.5rem; margin-bottom: 1rem;">
                                <span style="background: rgba(59, 130, 246, 0.1); color: var(--primary); padding: 0.25rem 0.75rem; border-radius: 1rem; font-size: 0.75rem; font-weight: 600;">SSL Security</span>
                                <span style="background: rgba(139, 92, 246, 0.1); color: var(--secondary); padding: 0.25rem 0.75rem; border-radius: 1rem; font-size: 0.75rem; font-weight: 600;">GDPR Compliant</span>
                            </div>
                        </div>

                        <a href="/register?plan={{ $plan->id }}" 
                           class="btn {{ $plan->name === 'Enterprise' ? 'btn-primary' : 'btn-secondary' }}" 
                           style="margin-top: 2rem; width: 100%; justify-content: center;">
                            {{ $plan->name === 'Enterprise' ? 'Start Free Trial' : 'Get Started' }}
                        </a>
                    </div>
                @endforeach
            </div>

            <!-- Money Back Guarantee -->
            <div class="text-center" style="margin-top: 4rem; padding: 2rem; background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(139, 92, 246, 0.02)); border-radius: 1.5rem;" data-aos="fade-up" data-aos-delay="400">
                <div style="display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;">
                    <i data-lucide="shield-check" style="width: 2rem; height: 2rem; color: var(--primary); margin-right: 1rem;"></i>
                    <h3 style="margin: 0; font-size: 1.25rem; font-weight: 700; color: var(--text-main);">30-Day Money-Back Guarantee</h3>
                </div>
                <p style="margin: 0; color: var(--text-muted); max-width: 500px;">Not satisfied? Get a full refund within 30 days. No questions asked.</p>
            </div>

            <!-- Comparison Table -->
            <div class="comparison-section" style="margin-top: 6rem;" data-aos="fade-up" data-aos-delay="500">
                <h3 style="text-align: center; font-size: 2rem; margin-bottom: 3rem; font-weight: 900;">Compare All Features</h3>
                <div class="comparison-table" style="background: linear-gradient(135deg, rgba(15, 15, 15, 0.95), rgba(20, 20, 20, 0.9)); border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 1.5rem; overflow: hidden; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4); backdrop-filter: blur(20px);">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), rgba(139, 92, 246, 0.1));">
                                <th style="padding: 1.5rem; text-align: left; font-weight: 600; color: #ffffff; border-bottom: 1px solid rgba(255, 255, 255, 0.15);">Features</th>
                                <th style="padding: 1.5rem; text-align: center; font-weight: 600; color: #ffffff; border-bottom: 1px solid rgba(255, 255, 255, 0.15);">Starter</th>
                                <th style="padding: 1.5rem; text-align: center; font-weight: 600; color: var(--primary); border-bottom: 1px solid rgba(255, 255, 255, 0.15);">Professional</th>
                                <th style="padding: 1.5rem; text-align: center; font-weight: 600; color: #ffffff; border-bottom: 1px solid rgba(255, 255, 255, 0.15);">Enterprise</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="padding: 1.5rem; border-bottom: 1px solid rgba(255, 255, 255, 0.15); color: rgba(255, 255, 255, 0.9);">Multi-Branch Management</td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                            </tr>
                            <tr>
                                <td style="padding: 1.5rem; border-bottom: 1px solid rgba(255, 255, 255, 0.15); color: rgba(255, 255, 255, 0.9);">Advanced Analytics</td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                            </tr>
                            <tr>
                                <td style="padding: 1.5rem; border-bottom: 1px solid rgba(255, 255, 255, 0.15); color: rgba(255, 255, 255, 0.9);">API Access</td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                            </tr>
                            <tr>
                                <td style="padding: 1.5rem; border-bottom: 1px solid rgba(255, 255, 255, 0.15); color: rgba(255, 255, 255, 0.9);">Priority Support</td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                                <td style="padding: 1.5rem; text-align: center; border-bottom: 1px solid rgba(255, 255, 255, 0.15);"><i data-lucide="check" style="color: var(--primary);"></i></td>
                            </tr>
                            <tr>
                                <td style="padding: 1.5rem; color: rgba(255, 255, 255, 0.9);">Custom Integrations</td>
                                <td style="padding: 1.5rem; text-align: center;"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center;"><i data-lucide="x" style="color: rgba(255, 255, 255, 0.5);"></i></td>
                                <td style="padding: 1.5rem; text-align: center;"><i data-lucide="check" style="color: var(--primary);"></i></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- Testimonials Section -->
        <section id="testimonials" class="pricing-section" style="padding: 8rem 0;">
            <div class="text-center" data-aos="fade-up">
                <div class="hero-badge" style="margin-bottom: 1rem;">
                    <i class="fas fa-quote-left" style="margin-right: 0.5rem;"></i>
                    SUCCESS STORIES
                </div>
                <h2 style="font-size: 3rem; margin-bottom: 1.5rem; font-weight: 900;">Loved by Thousands</h2>
                <p style="color: var(--text-muted); font-size: 1.25rem; max-width: 600px; margin: 0 auto;">See what business owners are saying about Vecna ERP.</p>
            </div>
            
            <div class="feature-grid" style="margin-top: 4rem;">
                <div class="feature-card" data-aos="fade-up" data-aos-delay="100">
                    <div style="display: flex; align-items: center; margin-bottom: 1.5rem;">
                        <img src="https://picsum.photos/seed/user1/60/60.jpg" alt="User" style="width: 60px; height: 60px; border-radius: 50%; margin-right: 1rem;">
                        <div>
                            <h4 style="margin: 0; color: var(--text-main);">Sarah Johnson</h4>
                            <p style="margin: 0; color: var(--text-muted); font-size: 0.875rem;">CEO, RetailChain Ltd</p>
                        </div>
                    </div>
                    <p style="color: var(--text-muted); line-height: 1.7;">"Vecna ERP transformed how we manage our 15 locations. Inventory accuracy improved by 40% and we saved 20 hours weekly in admin work."</p>
                    <div style="margin-top: 1.5rem; color: var(--primary);">
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                    </div>
                </div>
                
                <div class="feature-card" data-aos="fade-up" data-aos-delay="200">
                    <div style="display: flex; align-items: center; margin-bottom: 1.5rem;">
                        <img src="https://picsum.photos/seed/user2/60/60.jpg" alt="User" style="width: 60px; height: 60px; border-radius: 50%; margin-right: 1rem;">
                        <div>
                            <h4 style="margin: 0; color: var(--text-main);">Michael Chen</h4>
                            <p style="margin: 0; color: var(--text-muted); font-size: 0.875rem;">Owner, TechStore Africa</p>
                        </div>
                    </div>
                    <p style="color: var(--text-muted); line-height: 1.7;">"The financial insights alone paid for the system. We finally have real-time visibility into our profitability across all departments."</p>
                    <div style="margin-top: 1.5rem; color: var(--primary);">
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                    </div>
                </div>
                
                <div class="feature-card" data-aos="fade-up" data-aos-delay="300">
                    <div style="display: flex; align-items: center; margin-bottom: 1.5rem;">
                        <img src="https://picsum.photos/seed/user3/60/60.jpg" alt="User" style="width: 60px; height: 60px; border-radius: 50%; margin-right: 1rem;">
                        <div>
                            <h4 style="margin: 0; color: var(--text-main);">Grace Kimani</h4>
                            <p style="margin: 0; color: var(--text-muted); font-size: 0.875rem;">Director, Fashion Hub</p>
                        </div>
                    </div>
                    <p style="color: var(--text-muted); line-height: 1.7;">"Customer support is exceptional. The POS system is lightning fast, and our team loves how intuitive it is to use."</p>
                    <div style="margin-top: 1.5rem; color: var(--primary);">
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                        <i class="fas fa-star"></i>
                    </div>
                </div>
            </div>
        </section>

        <!-- FAQ Section -->
        <section id="faq" class="faq-section" data-aos="fade-up">
            <div class="text-center">
                <div class="hero-badge" style="margin-bottom: 1rem;">
                    <i class="fas fa-question-circle" style="margin-right: 0.5rem;"></i>
                    FREQUENTLY ASKED QUESTIONS
                </div>
                <h2 style="font-size: 2.5rem; margin-bottom: 1.5rem; font-weight: 900;">Got Questions?</h2>
                <p style="color: var(--text-muted); font-size: 1.125rem; max-width: 600px; margin: 0 auto;">Everything you need to know about Vecna ERP</p>
            </div>
            
            <div class="faq-list" style="margin-top: 3rem;">
                <div class="faq-item" data-aos="fade-up" data-aos-delay="100">
                    <div class="faq-question">
                        <span>How long does implementation take?</span>
                        <i data-lucide="chevron-down" class="faq-icon" style="width: 1.25rem; height: 1.25rem;"></i>
                    </div>
                    <div class="faq-answer">
                        Most businesses are fully operational within 2-4 weeks. Our dedicated implementation team ensures a smooth transition with minimal disruption to your operations.
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up" data-aos-delay="200">
                    <div class="faq-question">
                        <span>Can I migrate my existing data?</span>
                        <i data-lucide="chevron-down" class="faq-icon" style="width: 1.25rem; height: 1.25rem;"></i>
                    </div>
                    <div class="faq-answer">
                        Yes! We provide free data migration services for all new customers. Our team can import data from Excel, CSV, and most existing ERP systems.
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up" data-aos-delay="300">
                    <div class="faq-question">
                        <span>Is my data secure?</span>
                        <i data-lucide="chevron-down" class="faq-icon" style="width: 1.25rem; height: 1.25rem;"></i>
                    </div>
                    <div class="faq-answer">
                        Absolutely. We use bank-level 256-bit encryption, conduct regular security audits, and are compliant with GDPR and other international data protection standards.
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up" data-aos-delay="400">
                    <div class="faq-question">
                        <span>What kind of support do you provide?</span>
                        <i data-lucide="chevron-down" class="faq-icon" style="width: 1.25rem; height: 1.25rem;"></i>
                    </div>
                    <div class="faq-answer">
                        We offer 24/7 premium support via phone, email, and live chat. Plus, every customer gets a dedicated account manager and access to our extensive knowledge base.
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up" data-aos-delay="500">
                    <div class="faq-question">
                        <span>Can I customize the system?</span>
                        <i data-lucide="chevron-down" class="faq-icon" style="width: 1.25rem; height: 1.25rem;"></i>
                    </div>
                    <div class="faq-answer">
                        Yes! Vecna ERP is highly customizable. We can tailor workflows, reports, dashboards, and even develop custom modules to fit your unique business needs.
                    </div>
                </div>
            </div>
        </section>

        <!-- CTA Section -->
        <section class="pricing-section" style="padding: 6rem 0; background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(139, 92, 246, 0.05)); border-radius: 2rem; margin: 4rem 0;">
            <div class="text-center" data-aos="fade-up">
                <h2 style="font-size: 2.5rem; margin-bottom: 1.5rem; font-weight: 900;">Ready to Transform Your Business?</h2>
                <p style="color: var(--text-muted); font-size: 1.25rem; max-width: 600px; margin: 0 auto 2rem;">Join thousands of successful businesses using Vecna ERP to scale their operations.</p>
                <div class="hero-actions">
                    <a href="/register" class="btn btn-primary btn-hero">
                        Start Free Trial <i data-lucide="arrow-right" style="width: 1.25rem; height: 1.25rem;"></i>
                    </a>
                    <a href="/contact" class="btn btn-secondary btn-hero">
                        Schedule Demo <i data-lucide="calendar" style="width: 1.25rem; height: 1.25rem;"></i>
                    </a>
                </div>
            </div>
        </section>
    </div>

    <!-- Enhanced Footer -->
    <footer>
        <div class="container">
            <a href="/" class="footer-logo">VECNA</a>
            <p style="color: var(--text-muted); margin-bottom: 2rem; max-width: 600px; margin-left: auto; margin-right: auto;">
                The intelligent operating system for modern businesses. Built with ❤️ in Kenya for the world.
            </p>
            <div style="display: flex; justify-content: center; gap: 2rem; margin-bottom: 2rem;">
                <a href="#" style="color: var(--text-muted); transition: color 0.3s;"><i class="fab fa-twitter"></i></a>
                <a href="#" style="color: var(--text-muted); transition: color 0.3s;"><i class="fab fa-linkedin"></i></a>
                <a href="#" style="color: var(--text-muted); transition: color 0.3s;"><i class="fab fa-facebook"></i></a>
                <a href="#" style="color: var(--text-muted); transition: color 0.3s;"><i class="fab fa-instagram"></i></a>
            </div>
            <p class="copyright">&copy; {{ date('Y') }} Vecna Technologies. Built for the modern enterprise.</p>
        </div>
    </footer>

    <!-- Enhanced JavaScript -->
    <script>
        // Initialize particle effects
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            if (!particlesContainer) return;
            
            const particleCount = 50;
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                particle.style.left = Math.random() * 100 + '%';
                particle.style.animationDelay = Math.random() * 20 + 's';
                particle.style.animationDuration = (15 + Math.random() * 15) + 's';
                particlesContainer.appendChild(particle);
            }
        }

        // Initialize particles on page load
        createParticles();

        // Initialize AOS
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Initialize Lucide icons
        lucide.createIcons();

        // Mobile menu toggle
        const mobileMenuToggle = document.getElementById('mobileMenuToggle');
        const navLinks = document.querySelector('.nav-links');
        
        if (mobileMenuToggle) {
            mobileMenuToggle.addEventListener('click', function() {
                navLinks.classList.toggle('active');
                const icon = this.querySelector('i');
                if (navLinks.classList.contains('active')) {
                    icon.setAttribute('data-lucide', 'x');
                } else {
                    icon.setAttribute('data-lucide', 'menu');
                }
                lucide.createIcons();
            });
        }

        // FAQ toggle functionality
        document.querySelectorAll('.faq-question').forEach(question => {
            question.addEventListener('click', function() {
                const faqItem = this.parentElement;
                const isActive = faqItem.classList.contains('active');
                
                // Close all other FAQ items
                document.querySelectorAll('.faq-item').forEach(item => {
                    item.classList.remove('active');
                });
                
                // Toggle current FAQ item
                if (!isActive) {
                    faqItem.classList.add('active');
                }
            });
        });

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('navbar');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // Smooth scrolling for navigation links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                    // Close mobile menu if open
                    navLinks.classList.remove('active');
                    const icon = mobileMenuToggle.querySelector('i');
                    icon.setAttribute('data-lucide', 'menu');
                    lucide.createIcons();
                }
            });
        });

        // Pricing toggle functionality
        const toggleBtns = document.querySelectorAll('.toggle-btn');
        const priceElements = document.querySelectorAll('.price .amount');
        
        toggleBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                // Remove active class from all buttons
                toggleBtns.forEach(b => {
                    b.classList.remove('active');
                    b.style.background = 'transparent';
                    b.style.color = 'var(--text-main)';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                this.style.background = 'var(--primary)';
                this.style.color = 'white';
                
                // Update prices based on toggle
                const isAnnual = this.textContent.includes('Annual');
                priceElements.forEach(priceElement => {
                    const currentPrice = parseInt(priceElement.textContent.replace(/,/g, ''));
                    if (isAnnual) {
                        // Apply 20% discount for annual
                        const annualPrice = Math.round(currentPrice * 12 * 0.8);
                        priceElement.textContent = annualPrice.toLocaleString();
                    } else {
                        // Show monthly price
                        const monthlyPrice = Math.round(currentPrice / 12 / 0.8);
                        priceElement.textContent = monthlyPrice.toLocaleString();
                    }
                });
            });
        });

        // Add hover effect to cards
        document.querySelectorAll('.feature-card, .pricing-card, .stat-card, .integration-item').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-5px)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
            });
        });

        // Counter animation for stats
        function animateCounter(element, target, duration = 2000) {
            let start = 0;
            const increment = target / (duration / 16);
            const timer = setInterval(() => {
                start += increment;
                if (start >= target) {
                    element.textContent = element.getAttribute('data-target');
                    clearInterval(timer);
                } else {
                    element.textContent = Math.floor(start).toLocaleString();
                }
            }, 16);
        }

        // Initialize counter animation when stats section is visible
        const observerOptions = {
            threshold: 0.5
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const statNumbers = entry.target.querySelectorAll('.stat-number');
                    statNumbers.forEach(stat => {
                        const target = stat.getAttribute('data-target') || stat.textContent;
                        stat.setAttribute('data-target', target);
                        animateCounter(stat, parseInt(target.replace(/[^0-9]/g, '')));
                    });
                    observer.unobserve(entry.target);
                }
            });
        }, observerOptions);

        const statsSection = document.querySelector('.stats-section');
        if (statsSection) {
            observer.observe(statsSection);
        }
    </script>
</body>

</html>