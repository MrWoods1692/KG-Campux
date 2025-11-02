<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KG校园墙 - 连接校园的信息桥梁</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&family=Montserrat:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&family=Roboto:wght@300;400;500;700&family=Open+Sans:wght@300;400;600;700&display=swap" rel="stylesheet">
    <!-- Three.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <!-- GSAP for animations -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.11.4/gsap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.11.4/ScrollTrigger.min.js"></script>
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#e6f0ff',
                            100: '#cce0ff',
                            200: '#99c2ff',
                            300: '#66a3ff',
                            400: '#3385ff',
                            500: '#0066ff',
                            600: '#0052cc',
                            700: '#003d99',
                            800: '#002966',
                            900: '#001433',
                        },
                        secondary: {
                            50: '#e6f7ff',
                            100: '#ccedff',
                            200: '#99dfff',
                            300: '#66d2ff',
                            400: '#33c4ff',
                            500: '#00b7ff',
                            600: '#0091cc',
                            700: '#006b99',
                            800: '#004566',
                            900: '#001f33',
                        },
                    },
                    fontFamily: {
                        poppins: ['Poppins', 'sans-serif'],
                        inter: ['Inter', 'sans-serif'],
                        montserrat: ['Montserrat', 'sans-serif'],
                    },
                },
            },
        }
    </script>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&family=Montserrat:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&family=Roboto:wght@300;400;500;700&family=Open+Sans:wght@300;400;600;700&display=swap');
        
        html {
            scroll-behavior: smooth;
        }
        
        body {
            font-family: 'Open Sans', sans-serif;
            overflow-x: hidden;
            background-color: #f0f9ff;
        }
        
        h1, h2, h3, h4, h5, h6 {
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
        }
        
        .playfair {
            font-family: 'Playfair Display', serif;
        }
        
        .roboto {
            font-family: 'Roboto', sans-serif;
        }
        
        .montserrat {
            font-family: 'Montserrat', sans-serif;
        }
        
        .inter {
            font-family: 'Inter', sans-serif;
        }
        
        .open-sans {
            font-family: 'Open Sans', sans-serif;
        }
        
        .hero-gradient {
            background-image: url('https://p9-flow-imagex-sign.byteimg.com/tos-cn-i-a9rns2rl98/rc/pc/super_tool/847f82700b424d8a8e514bcf0e3d8cb6~tplv-a9rns2rl98-image.image?rcl=202510182146434533F0C30ECD1A5D3874&rk3s=8e244e95&rrcfp=f06b921b&x-expires=1763387230&x-signature=1AKO1%2B5mYt4KqpEh9nHHqfLczYU%3D');
            background-size: cover;
            background-position: center;
            position: relative;
        }
        
        .hero-gradient::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(0, 102, 255, 0.9) 0%, rgba(0, 183, 255, 0.8) 100%);
            z-index: 0;
        }
        
        /* Glow effect */
        .glow-effect {
            position: relative;
            box-shadow: 0 0 15px rgba(0, 102, 255, 0.3);
        }
        
        .glow-effect::before {
            content: '';
            position: absolute;
            top: -5px;
            left: -5px;
            right: -5px;
            bottom: -5px;
            background: linear-gradient(45deg, #0066ff, #00b7ff, #0066ff);
            background-size: 400% 400%;
            border-radius: inherit;
            z-index: -1;
            filter: blur(10px);
            opacity: 0;
            transition: opacity 0.3s ease;
            animation: glowing 8s linear infinite;
        }
        
        .glow-effect:hover::before {
            opacity: 1;
        }
        
        @keyframes glowing {
            0% {
                background-position: 0% 50%;
            }
            50% {
                background-position: 100% 50%;
            }
            100% {
                background-position: 0% 50%;
            }
        }
        
        /* Neon text effect */
        .neon-text {
            text-shadow: 0 0 5px rgba(0, 102, 255, 0.5),
                         0 0 10px rgba(0, 102, 255, 0.3),
                         0 0 15px rgba(0, 102, 255, 0.1);
        }
        
        /* Light streak effect */
        .light-streak {
            position: relative;
            overflow: hidden;
        }
        
        .light-streak::after {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(
                to bottom right,
                rgba(255, 255, 255, 0) 0%,
                rgba(255, 255, 255, 0.3) 50%,
                rgba(255, 255, 255, 0) 100%
            );
            transform: rotate(45deg);
            animation: lightStreak 3s infinite;
        }
        
        @keyframes lightStreak {
            0% {
                transform: translateX(-100%) translateY(-100%) rotate(45deg);
            }
            100% {
                transform: translateX(100%) translateY(100%) rotate(45deg);
            }
        }
        
        /* 3D card effect */
        .card-3d {
            transform-style: preserve-3d;
            perspective: 1000px;
        }
        
        .card-3d-inner {
            transition: transform 0.6s;
            transform-style: preserve-3d;
        }
        
        .card-3d:hover .card-3d-inner {
            transform: rotateY(10deg) rotateX(5deg);
        }
        
        .card-3d-front {
            backface-visibility: hidden;
            position: relative;
        }
        
        /* Floating animation */
        @keyframes float {
            0% {
                transform: translateY(0px);
            }
            50% {
                transform: translateY(-10px);
            }
            100% {
                transform: translateY(0px);
            }
        }
        
        .float-animation {
            animation: float 6s ease-in-out infinite;
        }
        
        /* Scroll reveal animation */
        .scroll-reveal {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.8s ease, transform 0.8s ease;
        }
        
        .scroll-reveal.active {
            opacity: 1;
            transform: translateY(0);
        }
        
        /* Gradient border */
        .gradient-border {
            position: relative;
            border-radius: 2xl;
            z-index: 1;
        }
        
        .gradient-border::before {
            content: '';
            position: absolute;
            top: -2px;
            left: -2px;
            right: -2px;
            bottom: -2px;
            background: linear-gradient(135deg, #0066ff, #00b7ff, #0066ff);
            background-size: 400% 400%;
            border-radius: 2xl;
            z-index: -1;
            animation: gradientBorder 8s linear infinite;
        }
        
        @keyframes gradientBorder {
            0% {
                background-position: 0% 50%;
            }
            50% {
                background-position: 100% 50%;
            }
            100% {
                background-position: 0% 50%;
            }
        }
        
        /* Animated background */
        .animated-bg {
            position: relative;
            overflow: hidden;
        }
        
        .animated-bg::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 30% 50%, rgba(0, 102, 255, 0.1) 0%, transparent 50%),
                        radial-gradient(circle at 70% 20%, rgba(0, 183, 255, 0.1) 0%, transparent 50%);
            z-index: 0;
            animation: bgAnimation 15s ease infinite;
        }
        
        @keyframes bgAnimation {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }
        
        /* Footer glow effect */
        .footer-glow {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, #0a192f 0%, #172a46 100%);
        }
        
        .footer-glow::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url('https://p9-flow-imagex-sign.byteimg.com/tos-cn-i-a9rns2rl98/rc/pc/super_tool/0989f00a0b99452bbf23acd554b23a31~tplv-a9rns2rl98-image.image?rcl=2025101909553328704B364B553F8ACC46&rk3s=8e244e95&rrcfp=f06b921b&x-expires=1763430977&x-signature=y1UDvAYnDjkdo5DUOqKm2IvreMg%3D');
            background-size: cover;
            background-position: center;
            opacity: 0.25;
            z-index: 0;
            animation: footerGlow 20s linear infinite;
        }
        
        @keyframes footerGlow {
            0% {
                transform: scale(1) translate(0, 0);
            }
            25% {
                transform: scale(1.05) translate(-10px, -10px);
            }
            50% {
                transform: scale(1.1) translate(0, 0);
            }
            75% {
                transform: scale(1.05) translate(10px, 10px);
            }
            100% {
                transform: scale(1) translate(0, 0);
            }
        }
        
        /* Footer wave effect */
        .footer-wave {
            position: relative;
            height: 100px;
            overflow: hidden;
        }
        
        .footer-wave::before {
            content: '';
            position: absolute;
            width: 200%;
            height: 100%;
            top: 0;
            left: -50%;
            background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1440 320'%3E%3Cpath fill='%230066ff' fill-opacity='0.1' d='M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,128C672,128,768,160,864,176C960,192,1056,192,1152,176C1248,160,1344,128,1392,112L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z'%3E%3C/path%3E%3C/svg%3E");
            background-size: 50% 100px;
            animation: wave 10s linear infinite;
        }
        
        @keyframes wave {
            0% {
                transform: translateX(0);
            }
            100% {
                transform: translateX(-50%);
            }
        }
        
        /* Custom cursor */
        .custom-cursor {
            position: fixed;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: rgba(0, 102, 255, 0.3);
            backdrop-filter: blur(5px);
            pointer-events: none;
            z-index: 9999;
            transition: transform 0.1s ease;
        }
        
        /* Parallax effect */
        .parallax {
            perspective: 1000px;
            transform-style: preserve-3d;
        }
        
        .parallax-layer {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            transform: translateZ(0);
            transition: transform 0.3s ease;
        }
        
        /* Hover lift effect */
        .hover-lift {
            transition: all 0.3s ease;
            transform-origin: bottom center;
        }
        
        .hover-lift:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 20px 30px rgba(0, 0, 0, 0.1);
        }
        
        /* Progress bar */
        .progress-bar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            background: linear-gradient(90deg, #0066ff, #00b7ff);
            z-index: 9999;
            width: 0%;
            transition: width 0.1s ease;
        }
        
        .feature-card {
            transition: all 0.3s ease;
            border-radius: 2xl !important;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
        }
        
        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.15);
            border-color: rgba(0, 102, 255, 0.3);
        }
        
        .download-btn {
            transition: all 0.3s ease;
            border-radius: 12px !important;
            position: relative;
            overflow: hidden;
            z-index: 1;
        }
        
        .download-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: 0.5s;
            z-index: -1;
        }
        
        .download-btn:hover::before {
            left: 100%;
        }
        
        .download-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        
        .social-icon {
            transition: all 0.3s ease;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .social-icon:hover {
            transform: translateY(-5px) scale(1.1);
            background: rgba(255, 255, 255, 0.2);
        }
        
        #particles-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
        }
        
        .fade-in {
            opacity: 0;
            transform: translateY(20px);
            transition: opacity 0.6s ease, transform 0.6s ease;
        }
        
        .fade-in.active {
            opacity: 1;
            transform: translateY(0);
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 10px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f9ff;
        }
        
        ::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, #0066ff, #00b7ff);
            border-radius: 20px;
            box-shadow: 0 0 10px rgba(0, 102, 255, 0.3);
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, #0052cc, #0091cc);
        }
        
        /* Mobile menu animation */
        .mobile-menu {
            transition: transform 0.3s ease-in-out, box-shadow 0.3s ease-in-out;
            transform: translateX(-100%);
            border-radius: 0 20px 20px 0;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: 0 0 0 rgba(0, 102, 255, 0);
        }
        
        .mobile-menu.active {
            transform: translateX(0);
            box-shadow: 0 0 30px rgba(0, 102, 255, 0.2);
        }
        
        /* Pulse animation for CTA button */
        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(0, 102, 255, 0.7);
            }
            70% {
                box-shadow: 0 0 0 15px rgba(0, 102, 255, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(0, 102, 255, 0);
            }
        }
        
        .pulse-animation {
            animation: pulse 2s infinite;
            border-radius: 16px !important;
            position: relative;
            overflow: hidden;
            z-index: 1;
        }
        
        .pulse-animation::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 102, 255, 0.2), transparent);
            transition: 0.5s;
            z-index: -1;
        }
        
        .pulse-animation:hover::before {
            left: 100%;
        }
        
        /* Platform icons */
        .platform-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
        }
        
        .download-card:hover .platform-icon {
            transform: scale(1.2);
        }
        
        /* Testimonial card animation */
        .testimonial-card {
            transition: all 0.3s ease;
            border-radius: 2xl !important;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
        }
        
        .testimonial-card:hover {
            transform: scale(1.03);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.15);
            border-color: rgba(0, 102, 255, 0.3);
        }
        
        /* Glass morphism effect */
        .glass-effect {
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border-radius: 20px;
        }
        
        /* Liquid button effect */
        .liquid-button {
            position: relative;
            overflow: hidden;
            z-index: 1;
            transition: all 0.3s ease;
            border-radius: 16px;
        }
        
        .liquid-button::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: 0.6s;
            z-index: -1;
        }
        
        .liquid-button:hover::before {
            left: 100%;
        }
        
        .liquid-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        
        /* Navigation styling */
        nav {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            border-bottom: 1px solid rgba(255, 255, 255, 0.8);
            transition: all 0.3s ease;
        }
        
        nav.scrolled {
            box-shadow: 0 8px 30px rgba(0, 102, 255, 0.1);
            background: rgba(255, 255, 255, 0.98);
        }
        
        /* Back to top button */
        #back-to-top {
            border-radius: 50%;
            background: linear-gradient(135deg, #0066ff, #00b7ff);
            box-shadow: 0 4px 20px rgba(0, 102, 255, 0.3);
            transition: all 0.3s ease;
        }
        
        #back-to-top:hover {
            transform: translateY(-3px) scale(1.1);
            box-shadow: 0 6px 25px rgba(0, 102, 255, 0.4);
        }
        
        /* Card hover effects */
        .hover-card {
            transition: all 0.3s ease;
            border-radius: 2xl;
            overflow: hidden;
            position: relative;
            z-index: 1;
        }
        
        .hover-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(0, 102, 255, 0) 0%, rgba(0, 102, 255, 0.05) 100%);
            z-index: -1;
            transition: all 0.5s ease;
        }
        
        .hover-card:hover::before {
            background: linear-gradient(135deg, rgba(0, 102, 255, 0.1) 0%, rgba(0, 102, 255, 0.15) 100%);
        }
        
        /* Typography enhancements */
        .title-text {
            background: linear-gradient(90deg, #0066ff, #00b7ff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            position: relative;
        }
        
        .title-text::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 60px;
            height: 4px;
            background: linear-gradient(90deg, #0066ff, #00b7ff);
            border-radius: 2px;
        }
        
        /* Section backgrounds */
        .section-bg {
            background: linear-gradient(180deg, #ffffff, #f8faff);
            position: relative;
            overflow: hidden;
        }
        
        .section-bg::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%230066ff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            z-index: 0;
        }
        
        /* Download card styling */
        .download-card {
            border-radius: 2xl !important;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }
        
        .download-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.15);
            border-color: rgba(0, 102, 255, 0.3);
        }
        
        /* Author card styling */
        .author-card {
            border-radius: 2xl;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }
        
        .author-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 102, 255, 0.15);
            border-color: rgba(0, 102, 255, 0.3);
        }
        
        /* Footer styling */
        footer {
            position: relative;
            overflow: hidden;
        }
        
        footer::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            z-index: 0;
        }
        
        /* CTA section styling */
        .cta-section {
            background: linear-gradient(135deg, #0066ff, #00b7ff);
            position: relative;
            overflow: hidden;
            border-radius: 30px;
            box-shadow: 0 20px 60px rgba(0, 102, 255, 0.2);
            transition: all 0.3s ease;
        }
        
        .cta-section:hover {
            box-shadow: 0 25px 70px rgba(0, 102, 255, 0.3);
            transform: translateY(-5px);
        }
        
        .cta-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("data:image/svg+xml,%3Csvg width='100' height='100' viewBox='0 0 100 100' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M11 18c3.866 0 7-3.134 7-7s-3.134-7-7-7-7 3.134-7 7 3.134 7 7 7zm48 25c3.866 0 7-3.134 7-7s-3.134-7-7-7-7 3.134-7 7 3.134 7 7 7zm-43-7c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zm63 31c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zM34 90c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zm56-76c1.657 0 3-1.343 3-3s-1.343-3-3-3-3 1.343-3 3 1.343 3 3 3zM12 86c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm28-65c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm23-11c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zm-6 60c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm29 22c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zM32 63c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zm57-13c2.76 0 5-2.24 5-5s-2.24-5-5-5-5 2.24-5 5 2.24 5 5 5zm-9-21c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2zM60 91c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2zM35 41c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2zM12 60c1.105 0 2-.895 2-2s-.895-2-2-2-2 .895-2 2 .895 2 2 2z' fill='%23ffffff' fill-opacity='0.05' fill-rule='evenodd'/%3E%3C/svg%3E");
            z-index: 0;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Progress bar -->
    <div class="progress-bar" id="progress-bar"></div>
    
    <!-- Custom cursor -->
    <div class="custom-cursor" id="custom-cursor"></div>
    <!-- Navigation -->
    <nav class="bg-white shadow-md fixed w-full z-50">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <a href="#" class="flex-shrink-0 flex items-center">
                        <img class="h-10 w-auto" src="https://p3-flow-imagex-sign.byteimg.com/tos-cn-i-a9rns2rl98/rc/pc/super_tool/71b41c843e0e463fa8f6a602072419f3~tplv-a9rns2rl98-image.image?rcl=20251018213741560C2181E19C31D026F3&rk3s=8e244e95&rrcfp=f06b921b&x-expires=1763386681&x-signature=Ztq2%2Ft7DyiK2C7Wjo5bnLiApPs4%3D" alt="KG校园墙">
                        <span class="ml-2 text-xl font-bold text-primary-600 font-montserrat">KG校园墙</span>
                    </a>
                </div>
                
                <!-- Desktop Navigation -->
                <div class="hidden md:flex items-center space-x-8">
                    <a href="#home" class="text-primary-600 hover:text-primary-500 px-3 py-2 text-sm font-medium transition duration-150 ease-in-out">首页</a>
                    <a href="#features" class="text-gray-700 hover:text-primary-500 px-3 py-2 text-sm font-medium transition duration-150 ease-in-out">功能特点</a>
                    <a href="#download" class="text-gray-700 hover:text-primary-500 px-3 py-2 text-sm font-medium transition duration-150 ease-in-out">下载中心</a>
                    <a href="#about" class="text-gray-700 hover:text-primary-500 px-3 py-2 text-sm font-medium transition duration-150 ease-in-out">关于我们</a>
                    <a href="https://qm.qq.com/q/ASs0ZchtxQ" target="_blank" class="bg-primary-500 hover:bg-primary-600 text-white px-4 py-2 rounded-md text-sm font-medium transition duration-150 ease-in-out flex items-center">
                        <i class="fab fa-qq mr-2"></i>加入QQ群
                    </a>
                </div>
                
                <!-- Mobile menu button -->
                <div class="flex md:hidden items-center">
                    <button id="mobile-menu-button" class="text-gray-700 hover:text-primary-500 focus:outline-none">
                        <i class="fas fa-bars text-2xl"></i>
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Mobile Navigation -->
        <div id="mobile-menu" class="mobile-menu md:hidden bg-white shadow-lg absolute w-full">
            <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3">
                <a href="#home" class="block px-3 py-2 rounded-md text-base font-medium text-primary-600 hover:text-primary-500 hover:bg-gray-50">首页</a>
                <a href="#features" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-primary-500 hover:bg-gray-50">功能特点</a>
                <a href="#download" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-primary-500 hover:bg-gray-50">下载中心</a>
                <a href="#about" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-primary-500 hover:bg-gray-50">关于我们</a>
                <a href="https://qm.qq.com/q/ASs0ZchtxQ" target="_blank" class="block px-3 py-2 rounded-md text-base font-medium bg-primary-500 text-white hover:bg-primary-600 mt-4">
                    <i class="fab fa-qq mr-2"></i>加入QQ群
                </a>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero-gradient min-h-screen flex items-center pt-16 relative overflow-hidden">
        <div id="particles-bg"></div>
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-24 relative z-10">
            <div class="flex flex-col md:flex-row items-center">
                <div class="md:w-1/2 text-center md:text-left mb-10 md:mb-0">
                    <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold text-white leading-tight mb-6 neon-text playfair">
                        连接校园的<br><span class="text-yellow-300">信息桥梁</span>
                    </h1>
                    <p class="text-lg md:text-xl text-blue-50 mb-8 max-w-lg mx-auto md:mx-0 open-sans">
                        KG校园墙是专为大学生打造的信息交流平台，让校园动态、二手交易、失物招领、活动通知等信息一目了然。
                    </p>
                    <div class="flex flex-col sm:flex-row space-y-4 sm:space-y-0 sm:space-x-4 justify-center md:justify-start">
                        <a href="#download" class="bg-white text-primary-600 hover:bg-gray-100 px-6 py-3 rounded-lg text-lg font-medium transition duration-150 ease-in-out flex items-center justify-center pulse-animation">
                            <i class="fas fa-download mr-2"></i>立即下载
                        </a>
                        <a href="javascript:void(0)" onclick="openLink('https://qm.qq.com/q/ASs0ZchtxQ')" class="bg-primary-700 text-white hover:bg-primary-800 px-6 py-3 rounded-lg text-lg font-medium transition duration-150 ease-in-out flex items-center justify-center liquid-button">
                            <i class="fab fa-qq mr-2"></i>加入社群
                        </a>
                    </div>
                </div>
                <div class="md:w-1/2 flex justify-center">
                    <div class="card-3d">
                        <div class="card-3d-inner">
                            <div class="card-3d-front relative glow-effect">
                                <div class="absolute -inset-1 bg-gradient-to-r from-primary-500 to-secondary-500 rounded-lg blur opacity-75 group-hover:opacity-100 transition duration-1000"></div>
                                <div class="relative bg-white rounded-lg p-6 shadow-xl float-animation">
                                    <img src="https://p3-flow-imagex-sign.byteimg.com/tos-cn-i-a9rns2rl98/rc/pc/super_tool/71b41c843e0e463fa8f6a602072419f3~tplv-a9rns2rl98-image.image?rcl=20251018213741560C2181E19C31D026F3&rk3s=8e244e95&rrcfp=f06b921b&x-expires=1763386681&x-signature=Ztq2%2Ft7DyiK2C7Wjo5bnLiApPs4%3D" alt="KG校园墙" class="w-48 h-48 mx-auto mb-6">
                                    <h3 class="text-2xl font-bold text-center text-primary-600 mb-4">KG校园墙</h3>
                                    <p class="text-gray-600 text-center">让校园生活更便捷，信息交流更高效</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Wave divider -->
        <div class="absolute bottom-0 left-0 w-full overflow-hidden">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320" class="w-full h-auto">
                <path fill="#ffffff" fill-opacity="1" d="M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,128C672,128,768,160,864,176C960,192,1056,192,1152,176C1248,160,1344,128,1392,112L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path>
            </svg>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="py-20 section-bg">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4 playfair">功能特点</h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto open-sans">KG校园墙提供全方位的校园信息交流功能，满足学生日常生活、学习和社交需求</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <!-- Feature 1 -->
                <div class="feature-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in card-3d hover-lift">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="bg-primary-100 rounded-full w-16 h-16 flex items-center justify-center mb-6">
                                <i class="fas fa-bullhorn text-primary-600 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-3">校园动态</h3>
                            <p class="text-gray-600">及时了解校园内的各类活动、通知和新闻，不错过任何重要信息。</p>
                        </div>
                    </div>
                </div>
                
                <!-- Feature 2 -->
                <div class="feature-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in card-3d hover-lift" style="transition-delay: 0.2s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="bg-primary-100 rounded-full w-16 h-16 flex items-center justify-center mb-6">
                                <i class="fas fa-shopping-bolt text-primary-600 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-3">二手交易</h3>
                            <p class="text-gray-600">便捷发布和浏览二手物品信息，环保又省钱，让闲置物品流动起来。</p>
                        </div>
                    </div>
                </div>
                
                <!-- Feature 3 -->
                <div class="feature-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in card-3d hover-lift" style="transition-delay: 0.4s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="bg-primary-100 rounded-full w-16 h-16 flex items-center justify-center mb-6">
                                <i class="fas fa-search text-primary-600 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-3">失物招领</h3>
                            <p class="text-gray-600">快速发布和查找失物信息，提高物品找回率，为校园生活提供便利。</p>
                        </div>
                    </div>
                </div>
                
                <!-- Feature 4 -->
                <div class="feature-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in card-3d hover-lift" style="transition-delay: 0.6s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="bg-primary-100 rounded-full w-16 h-16 flex items-center justify-center mb-6">
                                <i class="fas fa-calendar-alt text-primary-600 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-3">活动通知</h3>
                            <p class="text-gray-600">浏览和参与校园内各类社团活动、讲座和比赛，丰富校园生活。</p>
                        </div>
                    </div>
                </div>
                
                <!-- Feature 5 -->
                <div class="feature-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in card-3d hover-lift" style="transition-delay: 0.8s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="bg-primary-100 rounded-full w-16 h-16 flex items-center justify-center mb-6">
                                <i class="fas fa-comments text-primary-600 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-3">匿名交流</h3>
                            <p class="text-gray-600">支持匿名发布和评论，让交流更自由，表达更真实。</p>
                        </div>
                    </div>
                </div>
                
                <!-- Feature 6 -->
                <div class="feature-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in card-3d hover-lift" style="transition-delay: 1s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="bg-primary-100 rounded-full w-16 h-16 flex items-center justify-center mb-6">
                                <i class="fas fa-mobile-alt text-primary-600 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-3">多端同步</h3>
                            <p class="text-gray-600">支持Windows、macOS、Linux、Android和iOS多平台，随时随地随时随地获取校园信息。</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Screenshots Section -->
    <section class="py-20 section-bg">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-3xl md:text-4xl font-bold mb-4 inline-block title-text playfair">应用截图</h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto mt-8 open-sans">直观了解KG校园墙的界面设计和功能布局</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <!-- Screenshot 1 -->
                <div class="hover-card bg-white rounded-xl shadow-lg overflow-hidden fade-in card-3d hover-lift">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="h-48 bg-primary-100 flex items-center justify-center">
                                <i class="fas fa-mobile-alt text-primary-300 text-6xl"></i>
                            </div>
                            <div class="p-6">
                                <h3 class="text-xl font-bold text-gray-900 mb-2">首页动态</h3>
                                <p class="text-gray-600">浏览校园内最新动态和热门话题，一键参与讨论</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Screenshot 2 -->
                <div class="hover-card bg-white rounded-xl shadow-lg overflow-hidden fade-in card-3d hover-lift" style="transition-delay: 0.2s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="h-48 bg-primary-100 flex items-center justify-center">
                                <i class="fas fa-shopping-bag text-primary-300 text-6xl"></i>
                            </div>
                            <div class="p-6">
                                <h3 class="text-xl font-bold text-gray-900 mb-2">二手市场</h3>
                                <p class="text-gray-600">发布和浏览二手物品信息，支持分类筛选和搜索</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Screenshot 3 -->
                <div class="hover-card bg-white rounded-xl shadow-lg overflow-hidden fade-in card-3d hover-lift" style="transition-delay: 0.4s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="h-48 bg-primary-100 flex items-center justify-center">
                                <i class="fas fa-search-plus text-primary-300 text-6xl"></i>
                            </div>
                            <div class="p-6">
                                <h3 class="text-xl font-bold text-gray-900 mb-2">失物招领</h3>
                                <p class="text-gray-600">发布寻物启事和招领信息，支持图片上传和位置标记</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Download Section -->
    <section id="download" class="py-20 bg-white">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4 playfair">下载中心</h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto open-sans">支持多种操作系统，随时随地体验KG校园墙</p>
            </div>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-6">
                <!-- Windows -->
                <div class="download-card bg-white rounded-3xl shadow-lg p-6 border border-gray-100 text-center fade-in card-3d hover-lift gradient-border">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="platform-icon text-blue-500">
                                <i class="fab fa-windows"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-2">Windows</h3>
                            <p class="text-gray-600 mb-4">支持 Windows 10 及以上版本</p>
                            <a href="#" class="download-btn inline-block light-streak bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-xl text-sm font-medium transition duration-150 ease-in-out">
                                <i class="fas fa-download mr-2"></i>下载
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- macOS -->
                <div class="download-card bg-white rounded-xl shadow-lg p-6 border border-gray-100 text-center fade-in card-3d hover-lift" style="transition-delay: 0.2s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="platform-icon text-gray-700">
                                <i class="fab fa-apple"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-2 roboto">macOS</h3>
                            <p class="text-gray-600 mb-4 open-sans">支持 macOS 10.14 及以上版本</p>
                            <a href="javascript:void(0)" onclick="downloadApp('macOS')" class="download-btn inline-block bg-gray-700 hover:bg-gray-800 text-white px-6 py-3 rounded-lg text-sm font-medium transition duration-150 ease-in-out">
                                <i class="fas fa-download mr-2"></i>下载
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Linux -->
                <div class="download-card bg-white rounded-xl shadow-lg p-6 border border-gray-100 text-center fade-in card-3d hover-lift" style="transition-delay: 0.4s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="platform-icon text-orange-500">
                                <i class="fab fa-linux"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-2 roboto">Linux</h3>
                            <p class="text-gray-600 mb-4 open-sans">支持 Debian13 及以上版本</p>
                            <a href="javascript:void(0)" onclick="downloadApp('Linux')" class="download-btn inline-block bg-orange-500 hover:bg-orange-600 text-white px-6 py-3 rounded-lg text-sm font-medium transition duration-150 ease-in-out">
                                <i class="fas fa-download mr-2"></i>下载
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Android -->
                <div class="download-card bg-white rounded-xl shadow-lg p-6 border border-gray-100 text-center fade-in card-3d hover-lift" style="transition-delay: 0.6s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="platform-icon text-green-500">
                                <i class="fab fa-android"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-2 roboto">Android</h3>
                            <p class="text-gray-600 mb-4 open-sans">支持 Android 10 及以上版本</p>
                            <a href="./APP/Campux.apk" target="_blank" class="download-btn inline-block bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-lg text-sm font-medium transition duration-150 ease-in-out">
                                <i class="fas fa-download mr-2"></i>下载
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- iOS -->
                <div class="download-card bg-white rounded-xl shadow-lg p-6 border border-gray-100 text-center fade-in card-3d hover-lift" style="transition-delay: 0.8s;">
                    <div class="card-3d-inner">
                        <div class="card-3d-front">
                            <div class="platform-icon text-gray-800">
                                <i class="fab fa-app-store-ios"></i>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 mb-2 roboto">iOS</h3>
                            <p class="text-gray-600 mb-4 open-sans">支持 iOS 12.0 及以上版本</p>
                            <a href="javascript:void(0)" onclick="downloadApp('iOS')" class="download-btn inline-block bg-gray-800 hover:bg-black text-white px-6 py-3 rounded-lg text-sm font-medium transition duration-150 ease-in-out">
                                <i class="fas fa-download mr-2"></i>下载
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mt-16 text-center">
                <p class="text-gray-600 mb-6">或者通过以下方式获取最新版本</p>
                <a href="https://github.com/MrWoods1692/KG-Campux" target="_blank" class="inline-flex items-center bg-gray-800 hover:bg-gray-900 text-white px-6 py-3 rounded-lg text-lg font-medium transition duration-150 ease-in-out">
                    <i class="fab fa-github mr-3 text-2xl"></i>
                    <span>访问 GitHub 仓库</span>
                </a>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="py-20 section-bg">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-3xl md:text-4xl font-bold mb-4 inline-block title-text playfair">用户评价</h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto mt-8 open-sans">听听其他同学对KG校园墙的使用体验</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <!-- Testimonial 1 -->
                <div class="testimonial-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in">
                    <div class="flex items-center mb-6">
                        <div class="text-yellow-400 flex">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                        </div>
                        <span class="ml-2 text-gray-600">5.0</span>
                    </div>
                    <p class="text-gray-600 mb-6">"KG校园墙真的太方便了！通过它我轻松找到了丢失的校园卡，还卖掉了很多闲置的 textbooks。界面简洁，功能实用，强烈推荐给所有大学生！"</p>
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-primary-100 rounded-full flex items-center justify-center text-primary-600 font-bold">
                            L
                        </div>
                        <div class="ml-4">
                            <h4 class="text-lg font-semibold text-gray-900">李同学</h4>
                            <p class="text-gray-600"></p>
                        </div>
                    </div>
                </div>
                
                <!-- Testimonial 2 -->
                <div class="testimonial-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in" style="transition-delay: 0.2s;">
                    <div class="flex items-center mb-6">
                        <div class="text-yellow-400 flex">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star-half-alt"></i>
                        </div>
                        <span class="ml-2 text-gray-600">4.5</span>
                    </div>
                    <p class="text-gray-600 mb-6">"作为学生会成员，我们经常需要发布活动通知。KG校园墙的活动功能非常好用，能够快速触达大量学生，大大提高了我们的工作效率。"</p>
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-primary-100 rounded-full flex items-center justify-center text-primary-600 font-bold">
                            W
                        </div>
                        <div class="ml-4">
                            <h4 class="text-lg font-semibold text-gray-900">王同学</h4>
                            <p class="text-gray-600"></p>
                        </div>
                    </div>
                </div>
                
                <!-- Testimonial 3 -->
                <div class="testimonial-card bg-white rounded-xl shadow-lg p-8 border border-gray-100 fade-in" style="transition-delay: 0.4s;">
                    <div class="flex items-center mb-6">
                        <div class="text-yellow-400 flex">
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="fas fa-star"></i>
                            <i class="far fa-star"></i>
                        </div>
                        <span class="ml-2 text-gray-600">4.0</span>
                    </div>
                    <p class="text-gray-600 mb-6">"匿名交流功能让我能够自由表达想法，不用担心被认出来。二手交易板块也帮我节省了不少钱，买了很多性价比高的学习资料和生活用品。"</p>
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-primary-100 rounded-full flex items-center justify-center text-primary-600 font-bold">
                            Z
                        </div>
                        <div class="ml-4">
                            <h4 class="text-lg font-semibold text-gray-900">张同学</h4>
                            <p class="text-gray-600"></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="py-20 bg-white">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-16">
                <h2 class="text-3xl md:text-4xl font-bold mb-4 inline-block title-text">关于我们</h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto mt-8">了解KG校园墙的开发团队和愿景</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-12 items-center">
                <div class="fade-in">
                    <h3 class="text-2xl font-bold text-gray-900 mb-4">我们的故事</h3>
                    <p class="text-gray-600 mb-6">KG校园墙由一群热爱编程和校园生活的大学生开发，旨在解决校园信息不对称的问题，为同学们提供一个便捷、高效的信息交流平台。</p>
                    <p class="text-gray-600 mb-6">我们深知校园生活中的各种需求和痛点，因此致力于打造一个功能全面、易于使用的校园服务应用，让每一位同学都能从中受益。</p>
                    <p class="text-gray-600">目前，KG校园墙已经在多所高校得到广泛使用，我们将继续努力，不断完善产品功能，为更多同学提供优质服务。</p>
                </div>
                
                <div class="fade-in" style="transition-delay: 0.3s;">
                    <div class="author-card p-8">
                        <h3 class="text-2xl font-bold text-gray-900 mb-6">联系我们</h3>
                        
                        <div class="space-y-6">
                            <div class="flex items-start">
                                <div class="bg-primary-100 rounded-full w-10 h-10 flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-envelope text-primary-600"></i>
                                </div>
                                <div class="ml-4">
                                    <h4 class="text-lg font-semibold text-gray-900">邮箱</h4>
                                    <p class="text-gray-600">mr.woods1692@gmail.com</p>
                                </div>
                            </div>
                            
                            <div class="flex items-start">
                                <div class="bg-primary-100 rounded-full w-10 h-10 flex items-center justify-center flex-shrink-0">
                                    <i class="fab fa-github text-primary-600"></i>
                                </div>
                                <div class="ml-4">
                                    <h4 class="text-lg font-semibold text-gray-900">GitHub</h4>
                                    <a href="https://github.com/MrWoods1692/KG-Campux" target="_blank" class="text-primary-600 hover:text-primary-500">github.com/MrWoods1692/KG-Campux</a>
                                </div>
                            </div>
                            
                            <div class="flex items-start">
                                <div class="bg-primary-100 rounded-full w-10 h-10 flex items-center justify-center flex-shrink-0">
                                    <i class="fab fa-qq text-primary-600"></i>
                                </div>
                                <div class="ml-4">
                                    <h4 class="text-lg font-semibold text-gray-900">QQ群</h4>
                                    <a href="https://qm.qq.com/q/ASs0ZchtxQ" target="_blank" class="text-primary-600 hover:text-primary-500">点击加入QQ群聊【校园墙】</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="py-32 cta-section text-white">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <h2 class="text-3xl md:text-4xl font-bold mb-6">加入KG校园墙，开启便捷校园生活</h2>
            <p class="text-xl mb-8 max-w-3xl mx-auto">立即下载KG校园墙，体验全方位的校园信息服务</p>
            <div class="flex flex-col sm:flex-row space-y-4 sm:space-y-0 sm:space-x-4 justify-center">
                <a href="#download" class="bg-white text-primary-600 hover:bg-gray-100 px-8 py-4 rounded-lg text-lg font-medium transition duration-150 ease-in-out flex items-center justify-center pulse-animation">
                    <i class="fas fa-download mr-2"></i>立即下载
                </a>
                <a href="https://qm.qq.com/q/ASs0ZchtxQ" target="_blank" class="bg-primary-700 text-white hover:bg-primary-800 px-8 py-4 rounded-lg text-lg font-medium transition duration-150 ease-in-out flex items-center justify-center">
                    <i class="fab fa-qq mr-2"></i>加入社群
                </a>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-gray-900 text-white py-16 footer-glow mt-12">
        <div class="footer-wave"></div>
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
                <div>
                    <div class="flex items-center mb-6">
                        <img class="h-10 w-auto" src="https://p3-flow-imagex-sign.byteimg.com/tos-cn-i-a9rns2rl98/rc/pc/super_tool/71b41c843e0e463fa8f6a602072419f3~tplv-a9rns2rl98-image.image?rcl=20251018213741560C2181E19C31D026F3&rk3s=8e244e95&rrcfp=f06b921b&x-expires=1763386681&x-signature=Ztq2%2Ft7DyiK2C7Wjo5bnLiApPs4%3D" alt="KG校园墙">
                        <span class="ml-2 text-xl font-bold text-white font-montserrat neon-text">KG校园墙</span>
                    </div>
                    <p class="text-gray-400 mb-6">连接校园的信息桥梁，让校园生活更便捷</p>
                    <div class="flex space-x-4">
                        <a href="https://github.com/MrWoods1692/KG-Campux" target="_blank" class="social-icon text-gray-400 hover:text-white glow-effect">
                            <i class="fab fa-github text-xl"></i>
                        </a>
                        <a href="https://qm.qq.com/q/ASs0ZchtxQ" target="_blank" class="social-icon text-gray-400 hover:text-white glow-effect">
                            <i class="fab fa-qq text-xl"></i>
                        </a>
                    </div>
                </div>
                
                <div>
                    <h3 class="text-lg font-semibold mb-6">快速链接</h3>
                    <ul class="space-y-3">
                        <li><a href="#home" class="text-gray-400 hover:text-white transition duration-150 ease-in-out">首页</a></li>
                        <li><a href="#features" class="text-gray-400 hover:text-white transition duration-150 ease-in-out">功能特点</a></li>
                        <li><a href="#download" class="text-gray-400 hover:text-white transition duration-150 ease-in-out">下载中心</a></li>
                        <li><a href="#about" class="text-gray-400 hover:text-white transition duration-150 ease-in-out">关于我们</a></li>
                    </ul>
                </div>
                
                <div>
                    <h3 class="text-lg font-semibold mb-6">关于作者</h3>
                    <div class="flex items-center mb-4">
                        <img src="https://p9-flow-imagex-sign.byteimg.com/tos-cn-i-a9rns2rl98/rc/pc/super_tool/be92c97294a1411f8e2019a3e9654a7b~tplv-a9rns2rl98-image.image?rcl=2025101821432152D4D7F08D6869D855AE&rk3s=8e244e95&rrcfp=f06b921b&x-expires=1763387025&x-signature=vrQ%2F0HpsRMbRbjfIbNbpWRk6j5Y%3D" alt="作者头像" class="w-16 h-16 rounded-full mr-4">
                        <div>
                            <h4 class="text-white font-semibold">Mr. Woods</h4>
                            <p class="text-gray-400">全栈开发工程师</p>
                        </div>
                    </div>
                    <p class="text-gray-400 mb-4">热爱编程和校园生活，致力于开发实用的校园服务应用，为学生提供便捷的信息交流平台。</p>
                    <a href="mailto:mr.woods1692@gmail.com" class="text-primary-400 hover:text-primary-300 transition duration-150 ease-in-out">
                        <i class="fas fa-envelope mr-2"></i>mr.woods1692@gmail.com
                    </a>
                </div>
                
                <div>
                    <h3 class="text-lg font-semibold mb-6">联系方式</h3>
                    <ul class="space-y-3">
                        <li class="flex items-start">
                            <i class="fas fa-envelope text-gray-400 mt-1 mr-3"></i>
                            <span class="text-gray-400">mr.woods1692@gmail.com</span>
                        </li>
                        <li class="flex items-start">
                            <i class="fab fa-github text-gray-400 mt-1 mr-3"></i>
                            <a href="https://github.com/MrWoods1692/KG-Campux" target="_blank" class="text-gray-400 hover:text-white transition duration-150 ease-in-out">github.com/MrWoods1692/KG-Campux</a>
                        </li>
                        <li class="flex items-start">
                            <i class="fab fa-qq text-gray-400 mt-1 mr-3"></i>
                            <a href="javascript:void(0)" onclick="openLink('https://qm.qq.com/q/ASs0ZchtxQ')" class="text-gray-400 hover:text-white transition duration-150 ease-in-out">点击加入QQ群聊【校园墙】</a>
                        </li>
                    </ul>
                </div>
            </div>
            
            <div class="border-t border-gray-800 mt-12 pt-8 flex flex-col md:flex-row justify-between items-center">
                <p class="text-gray-400 text-sm mb-4 md:mb-0">© 2025 KG校园墙. 保留所有权利.</p>
                <div class="flex space-x-6">
                    <a href="javascript:void(0)" onclick="openLink('https://github.com/MrWoods1692/KG-Campux')" class="text-gray-400 hover:text-white text-sm transition duration-150 ease-in-out">GitHub</a>
                    <a href="javascript:void(0)" onclick="openLink('https://qm.qq.com/q/ASs0ZchtxQ')" class="text-gray-400 hover:text-white text-sm transition duration-150 ease-in-out">QQ群</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Back to top button -->
    <button id="back-to-top" class="fixed bottom-24 right-8 bg-primary-500 hover:bg-primary-600 text-white w-12 h-12 rounded-full flex items-center justify-center shadow-lg transition duration-300 ease-in-out opacity-0 invisible z-40">
        <i class="fas fa-arrow-up"></i>
    </button>

    <script>
        // menu toggle
        const mobileMenuButton = document.getElementById('mobile-menu-button');
        const mobileMenu = document.getElementById('mobile-menu');
        const nav = document.querySelector('nav');
        
        mobileMenuButton.addEventListener('click', () => {
            mobileMenu.classList.toggle('active');
            mobileMenuButton.innerHTML = mobileMenu.classList.contains('active') 
                ? '<i class="fas fa-times text-2xl"></i>' 
                : '<i class="fas fa-bars text-2xl"></i>';
        });
        
        // Add scroll effect to navigation
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                nav.classList.add('scrolled');
            } else {
                nav.classList.remove('scrolled');
            }
        });
        
        // Close mobile menu when clicking on a link
        const mobileMenuLinks = mobileMenu.querySelectorAll('a');
        mobileMenuLinks.forEach(link => {
            link.addEventListener('click', () => {
                mobileMenu.classList.remove('active');
            });
        });
        
        // Scroll animation for fade-in elements
        const fadeElements = document.querySelectorAll('.fade-in');
        
        const fadeInOnScroll = () => {
            fadeElements.forEach(element => {
                const elementTop = element.getBoundingClientRect().top;
                const windowHeight = window.innerHeight;
                
                if (elementTop < windowHeight - 100) {
                    element.classList.add('active');
                }
            });
        };
        
        // Back to top button
        const backToTopButton = document.getElementById('back-to-top');
        
        const toggleBackToTopButton = () => {
            if (window.pageYOffset > 300) {
                backToTopButton.classList.remove('opacity-0', 'invisible');
                backToTopButton.classList.add('opacity-100', 'visible');
            } else {
                backToTopButton.classList.remove('opacity-100', 'visible');
                backToTopButton.classList.add('opacity-0', 'invisible');
            }
        };
        
        backToTopButton.addEventListener('click', () => {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });
        
        // Initialize Three.js particles background
        const initParticlesBackground = () => {
            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
            
            const renderer = new THREE.WebGLRenderer({ alpha: true });
            renderer.setSize(window.innerWidth, window.innerHeight);
            document.getElementById('particles-bg').appendChild(renderer.domElement);
            
            // Create particles
            const particlesGeometry = new THREE.BufferGeometry();
            const particlesCount = 1000;
            
            const posArray = new Float32Array(particlesCount * 3);
            
            for (let i = 0; i < particlesCount * 3; i++) {
                posArray[i] = (Math.random() - 0.5) * 5;
            }
            
            particlesGeometry.setAttribute('position', new THREE.BufferAttribute(posArray, 3));
            
            const particlesMaterial = new THREE.PointsMaterial({
                size: 0.005,
                color: 0xffffff,
                transparent: true,
                opacity: 0.8
            });
            
            const particlesMesh = new THREE.Points(particlesGeometry, particlesMaterial);
            scene.add(particlesMesh);
            
            camera.position.z = 2;
            
            // Animation
            const animate = () => {
                requestAnimationFrame(animate);
                
                particlesMesh.rotation.y += 0.001;
                particlesMesh.rotation.x += 0.0005;
                
                renderer.render(scene, camera);
            };
            
            animate();
            
            // Handle window resize
            window.addEventListener('resize', () => {
                camera.aspect = window.innerWidth / window.innerHeight;
                camera.updateProjectionMatrix();
                renderer.setSize(window.innerWidth, window.innerHeight);
            });
        };
        
        // Custom cursor
        const customCursor = document.getElementById('custom-cursor');
        
        document.addEventListener('mousemove', (e) => {
            customCursor.style.transform = `translate(${e.clientX - 10}px, ${e.clientY - 10}px)`;
            
            // Hide cursor when mouse leaves window
            if (e.clientX < 0 || e.clientX > window.innerWidth || e.clientY < 0 || e.clientY > window.innerHeight) {
                customCursor.style.opacity = '0';
            } else {
                customCursor.style.opacity = '1';
            }
        });
        
        // Progress bar
        const progressBar = document.getElementById('progress-bar');
        
        window.addEventListener('scroll', () => {
            const winScroll = document.body.scrollTop || document.documentElement.scrollTop;
            const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
            const scrolled = (winScroll / height) * 100;
            progressBar.style.width = scrolled + '%';
        });
        
        // Navigation and link handling functions
        function navigateTo(target) {
            // Close mobile menu if open
            mobileMenu.classList.remove('active');
            
            // Scroll to target section
            const element = document.querySelector(target);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth' });
            }
        }
        
        function openLink(url) {
            window.open(url, '_blank');
        }
        
        function downloadApp(platform) {
            // Show a notification for download
            alert(`正在准备${platform}版本的KG校园墙下载...`);
            
            // In a real application, this would redirect to the actual download URL
            console.log(`Downloading ${platform} version`);
        }
        
        // Initialize everything when DOM is loaded
        document.addEventListener('DOMContentLoaded', () => {
            fadeInOnScroll();
            initParticlesBackground();
            
            // Add event listeners
            window.addEventListener('scroll', () => {
                fadeInOnScroll();
                toggleBackToTopButton();
            });
        });
    </script>
</body>
</html>
