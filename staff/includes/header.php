<?php
/**
 * Sapphire Aesthetic & Luxury - Header Template
 */
require_once __DIR__ . '/../config/auth.php';
$currentUser = current_user();
$companyName = get_setting('company_name', 'Sapphire Aesthetic & Luxury');
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en" class="h-full dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?> | <?= htmlspecialchars($companyName) ?></title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;1,400&display=swap" rel="stylesheet">
    
    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- Theme Script (Prevents flash of wrong theme) -->
    <script>
        if (localStorage.getItem('sapphire_theme') === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }
    </script>

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                        serif: ['"Playfair Display"', 'serif'],
                    },
                    colors: {
                        gold: {
                            50: '#fbf9f4',
                            100: '#f6f2e6',
                            200: '#ede1ca',
                            300: '#dfc9a5',
                            400: '#cfae7d',
                            500: '#c5a880',
                            600: '#b48c59',
                            700: '#967043',
                            800: '#7a5a39',
                            900: '#644a31',
                        }
                    }
                }
            }
        }
    </script>
    
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        /* Custom scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: #c5a880; }

        .gold-gradient {
            background: linear-gradient(135deg, #dfc9a5 0%, #c5a880 50%, #967043 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* =================================================================
           HIGH-CONTRAST CLEAN LIGHT MODE OVERRIDES (ALL HR & CLINIC POS PAGES)
           ================================================================= */
        html:not(.dark) {
            color-scheme: light;
        }
        html:not(.dark) body {
            background-color: #f4f6f9;
            color: #0f172a;
        }
        html:not(.dark) .bg-slate-950 {
            background-color: #f4f6f9 !important;
            color: #0f172a !important;
        }

        /* Sidebar & Mobile Drawer in Light Mode */
        html:not(.dark) aside,
        html:not(.dark) #mobileDrawer > div.relative {
            background-color: #ffffff !important;
            border-color: #e2e8f0 !important;
            box-shadow: 2px 0 18px rgba(15, 23, 42, 0.05) !important;
        }
        html:not(.dark) aside .border-slate-800,
        html:not(.dark) aside .border-slate-800\/80,
        html:not(.dark) aside .border-slate-800\/60 {
            border-color: #e2e8f0 !important;
        }
        html:not(.dark) aside .bg-slate-950\/20,
        html:not(.dark) aside .bg-slate-950\/30,
        html:not(.dark) aside .bg-slate-950\/35,
        html:not(.dark) aside .bg-slate-950\/40,
        html:not(.dark) aside .bg-slate-950\/50 {
            background-color: #f8fafc !important;
        }
        html:not(.dark) aside nav a,
        html:not(.dark) #mobileDrawer nav a {
            color: #334155 !important;
        }
        html:not(.dark) aside nav a:hover,
        html:not(.dark) aside nav button:hover,
        html:not(.dark) #mobileDrawer nav a:hover {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
        }
        html:not(.dark) aside nav a.active-nav,
        html:not(.dark) aside nav a.bg-gold-500\/15 {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%) !important;
            color: #78350f !important;
            border: 1px solid #f59e0b !important;
            box-shadow: 0 2px 8px -2px rgba(245, 158, 11, 0.28) !important;
            font-weight: 700 !important;
        }
        html:not(.dark) aside nav a.active-nav.bg-sky-500\/20,
        html:not(.dark) aside nav a.active-nav.bg-emerald-500\/20,
        html:not(.dark) aside nav a.active-nav.bg-cyan-500\/20 {
            background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%) !important;
            color: #0c4a6e !important;
            border: 1px solid #38bdf8 !important;
            box-shadow: 0 2px 8px -2px rgba(14, 165, 233, 0.25) !important;
        }
        html:not(.dark) aside nav a.active-nav span {
            color: inherit !important;
        }

        /* Top Header in Light Mode */
        html:not(.dark) header {
            background-color: #ffffff !important;
            border-color: #e2e8f0 !important;
            box-shadow: 0 1px 4px 0 rgba(15, 23, 42, 0.05) !important;
        }
        html:not(.dark) header h1 {
            color: #0f172a !important;
        }
        html:not(.dark) header .bg-slate-800\/60,
        html:not(.dark) header .bg-slate-950\/70 {
            background-color: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #334155 !important;
        }

        /* Keep Modal Backdrops Translucent Dark */
        html:not(.dark) .fixed.inset-0.bg-slate-950\/80 {
            background-color: rgba(15, 23, 42, 0.58) !important;
        }

        /* Cards, Panels & Dark Gradient KPI Cards -> Clean Pure White in Light Mode */
        html:not(.dark) .bg-slate-900\/70,
        html:not(.dark) .bg-slate-900\/80,
        html:not(.dark) .bg-slate-900\/85,
        html:not(.dark) .bg-slate-900\/90,
        html:not(.dark) .bg-slate-900\/95,
        html:not(.dark) .bg-slate-900 {
            background-color: #ffffff !important;
            color: #0f172a !important;
            border-color: #e2e8f0 !important;
            box-shadow: 0 4px 16px -4px rgba(15, 23, 42, 0.06), 0 1px 4px rgba(15, 23, 42, 0.03) !important;
        }
        /* Fix dark via-slate-900 / to-slate-900 gradient KPI cards on POS Dashboard! */
        html:not(.dark) [class*="via-slate-900"][class*="to-slate-900"]:not(.from-slate-900) {
            background-image: none !important;
            background-color: #ffffff !important;
            color: #0f172a !important;
            box-shadow: 0 4px 16px -4px rgba(15, 23, 42, 0.07) !important;
        }
        /* Fix Chart Header Strip gradients in Light Mode */
        html:not(.dark) .from-sky-600\/25 {
            background: linear-gradient(90deg, #e0f2fe 0%, #f0f9ff 100%) !important;
            border-color: #bae6fd !important;
        }
        html:not(.dark) .from-indigo-600\/25 {
            background: linear-gradient(90deg, #e0e7ff 0%, #eef2ff 100%) !important;
            border-color: #c7d2fe !important;
        }

        html:not(.dark) .border-slate-800,
        html:not(.dark) .border-slate-800\/80,
        html:not(.dark) .border-slate-800\/70,
        html:not(.dark) .border-slate-800\/60,
        html:not(.dark) .border-slate-700,
        html:not(.dark) .border-slate-700\/80,
        html:not(.dark) .border-slate-700\/60,
        html:not(.dark) .border-slate-700\/50 {
            border-color: #e2e8f0 !important;
        }
        html:not(.dark) .bg-slate-950\/80:not(.fixed),
        html:not(.dark) .bg-slate-950\/70,
        html:not(.dark) .bg-slate-950\/60,
        html:not(.dark) .bg-slate-950\/50,
        html:not(.dark) .bg-slate-950\/40,
        html:not(.dark) .bg-slate-950\/35,
        html:not(.dark) .bg-slate-950\/30,
        html:not(.dark) .bg-slate-950\/20 {
            background-color: #f8fafc !important;
            border-color: #e2e8f0 !important;
        }
        html:not(.dark) .bg-slate-800,
        html:not(.dark) .bg-slate-800\/40,
        html:not(.dark) .bg-slate-800\/50,
        html:not(.dark) .bg-slate-800\/60,
        html:not(.dark) .bg-slate-800\/70,
        html:not(.dark) .bg-slate-800\/80,
        html:not(.dark) .bg-slate-800\/90 {
            background-color: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #1e293b !important;
        }
        html:not(.dark) .hover\:bg-slate-800:hover,
        html:not(.dark) .hover\:bg-slate-800\/80:hover,
        html:not(.dark) .hover\:bg-slate-800\/60:hover,
        html:not(.dark) .hover\:bg-slate-800\/40:hover,
        html:not(.dark) .hover\:bg-slate-800\/35:hover,
        html:not(.dark) .hover\:bg-slate-700:hover {
            background-color: #e2e8f0 !important;
            color: #0f172a !important;
        }
        /* Fix buttons/links that had bg-slate-800 + text-white in dark mode */
        html:not(.dark) button.bg-slate-800,
        html:not(.dark) a.bg-slate-800,
        html:not(.dark) a.bg-slate-800\/90,
        html:not(.dark) button.bg-slate-800 *,
        html:not(.dark) a.bg-slate-800 *,
        html:not(.dark) a.bg-slate-800\/90 * {
            color: #0f172a !important;
        }

        /* Executive Dark Sapphire Welcome Banner preserved cleanly in Light Mode */
        html:not(.dark) .from-slate-900 {
            background: linear-gradient(135deg, #0f293a 0%, #163b50 55%, #0c1f2e 100%) !important;
            border-color: #1e4b63 !important;
            box-shadow: 0 12px 30px -8px rgba(16, 43, 59, 0.28) !important;
        }
        html:not(.dark) .from-slate-900 h2,
        html:not(.dark) .from-slate-900 h3 {
            color: #ffffff !important;
        }
        html:not(.dark) .from-slate-900 p {
            color: #cbd5e1 !important;
        }
        html:not(.dark) .from-slate-900 .gold-gradient {
            background: linear-gradient(135deg, #fef08a 0%, #f5c36c 55%, #eab308 100%) !important;
            -webkit-background-clip: text !important;
            -webkit-text-fill-color: transparent !important;
        }
        html:not(.dark) .from-slate-900 .text-gold-400 {
            color: #fde68a !important;
        }
        html:not(.dark) .from-slate-900 .text-sky-400 {
            color: #7dd3fc !important;
        }
        html:not(.dark) .from-slate-900 .bg-gold-500\/15,
        html:not(.dark) .from-slate-900 .bg-gold-500\/10 {
            background-color: rgba(250, 204, 21, 0.16) !important;
            border-color: rgba(250, 204, 21, 0.35) !important;
            color: #fef08a !important;
        }
        html:not(.dark) .from-slate-900 a.bg-slate-800\/90,
        html:not(.dark) .from-slate-900 .bg-slate-800 {
            background-color: rgba(255, 255, 255, 0.12) !important;
            border-color: rgba(255, 255, 255, 0.25) !important;
            color: #ffffff !important;
        }
        html:not(.dark) .from-slate-900 a.bg-slate-800\/90 * {
            color: #ffffff !important;
        }

        /* Typography & High-Contrast Ink in Light Mode */
        html:not(.dark) h1:not(.from-slate-900 *),
        html:not(.dark) h2:not(.from-slate-900 *),
        html:not(.dark) h3:not(.from-slate-900 *),
        html:not(.dark) h4:not(.from-slate-900 *) {
            color: #0f172a !important;
        }
        html:not(.dark) .text-white:not(.from-slate-900 *):not([class*="bg-emerald-500"]):not([class*="bg-emerald-600"]):not([class*="bg-rose-500"]):not([class*="bg-rose-600"]):not([class*="bg-indigo-500"]):not([class*="bg-blue-500"]):not([class*="bg-purple-500"]):not([class*="bg-violet-500"]):not([class*="bg-teal-500"]):not([class*="bg-red-500"]):not([class*="from-indigo-500"]):not([class*="from-violet-500"]):not([class*="from-rose-500"]) {
            color: #0f172a !important;
        }
        html:not(.dark) .text-slate-100 { color: #0f172a !important; }
        html:not(.dark) .text-slate-200 { color: #1e293b !important; }
        html:not(.dark) .text-slate-300 { color: #334155 !important; }
        html:not(.dark) .text-slate-400 { color: #475569 !important; }
        html:not(.dark) .text-slate-500 { color: #64748b !important; }
        html:not(.dark) .text-slate-600 { color: #475569 !important; }

        /* Solid Vibrant Pills keep crisp White or Dark-Ink contrast */
        html:not(.dark) .bg-rose-500,
        html:not(.dark) .bg-violet-500,
        html:not(.dark) .bg-blue-500 {
            color: #ffffff !important;
        }
        html:not(.dark) .bg-gold-500,
        html:not(.dark) .bg-sky-500,
        html:not(.dark) .bg-emerald-500,
        html:not(.dark) .bg-amber-500,
        html:not(.dark) .bg-cyan-500,
        html:not(.dark) .bg-orange-500 {
            color: #0f172a !important;
        }

        /* Tables in Light Mode */
        html:not(.dark) table thead,
        html:not(.dark) table thead tr {
            background-color: #f1f5f9 !important;
        }
        html:not(.dark) table thead th {
            color: #334155 !important;
            font-weight: 700 !important;
            border-color: #cbd5e1 !important;
        }
        html:not(.dark) table tbody tr {
            border-color: #e2e8f0 !important;
            color: #1e293b !important;
        }
        html:not(.dark) table tbody tr:nth-child(even) {
            background-color: #fafbfc !important;
        }
        html:not(.dark) table tbody tr:hover {
            background-color: #f1f5f9 !important;
        }
        html:not(.dark) table td {
            color: #1e293b !important;
        }

        /* Inputs & Selects in Light Mode */
        html:not(.dark) input,
        html:not(.dark) select,
        html:not(.dark) textarea {
            background-color: #ffffff !important;
            color: #0f172a !important;
            border-color: #cbd5e1 !important;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.04);
        }
        html:not(.dark) input:focus,
        html:not(.dark) select:focus,
        html:not(.dark) textarea:focus {
            border-color: #0369a1 !important;
            outline: none !important;
            box-shadow: 0 0 0 3px rgba(3, 105, 161, 0.14) !important;
        }
        html:not(.dark) input::placeholder,
        html:not(.dark) textarea::placeholder {
            color: #94a3b8 !important;
        }

        /* ALL Pastel Accent Text Colors Darkened for Crisp Readability on White */
        html:not(.dark) .text-gold-300,
        html:not(.dark) .text-gold-400 { color: #92400e !important; }
        html:not(.dark) .text-amber-300,
        html:not(.dark) .text-amber-400 { color: #b45309 !important; }
        html:not(.dark) .text-emerald-300,
        html:not(.dark) .text-emerald-400 { color: #047857 !important; }
        html:not(.dark) .text-teal-300,
        html:not(.dark) .text-teal-400 { color: #0f766e !important; }
        html:not(.dark) .text-sky-300,
        html:not(.dark) .text-sky-400 { color: #0369a1 !important; }
        html:not(.dark) .text-cyan-300,
        html:not(.dark) .text-cyan-400 { color: #0e7490 !important; }
        html:not(.dark) .text-blue-300,
        html:not(.dark) .text-blue-400 { color: #1d4ed8 !important; }
        html:not(.dark) .text-indigo-300,
        html:not(.dark) .text-indigo-400 { color: #4338ca !important; }
        html:not(.dark) .text-violet-300,
        html:not(.dark) .text-violet-400 { color: #6d28d9 !important; }
        html:not(.dark) .text-purple-300,
        html:not(.dark) .text-purple-400 { color: #7e22ce !important; }
        html:not(.dark) .text-pink-300,
        html:not(.dark) .text-pink-400 { color: #be185d !important; }
        html:not(.dark) .text-rose-300,
        html:not(.dark) .text-rose-400 { color: #be123c !important; }
        html:not(.dark) .text-orange-300,
        html:not(.dark) .text-orange-400 { color: #c2410c !important; }

        /* Rich Clean Pastel Badges & Tinted Action Tiles in Light Mode */
        html:not(.dark) .bg-emerald-500\/10,
        html:not(.dark) .bg-emerald-500\/15,
        html:not(.dark) .bg-emerald-500\/20 {
            background-color: #ecfdf5 !important;
            color: #065f46 !important;
            border-color: #a7f3d0 !important;
        }
        html:not(.dark) .bg-sky-500\/10,
        html:not(.dark) .bg-sky-500\/15,
        html:not(.dark) .bg-sky-500\/20 {
            background-color: #f0f9ff !important;
            color: #075985 !important;
            border-color: #bae6fd !important;
        }
        html:not(.dark) .bg-cyan-500\/10,
        html:not(.dark) .bg-cyan-500\/15,
        html:not(.dark) .bg-cyan-500\/20 {
            background-color: #ecfeff !important;
            color: #155e75 !important;
            border-color: #a5f3fc !important;
        }
        html:not(.dark) .bg-violet-500\/15,
        html:not(.dark) .bg-violet-500\/20 {
            background-color: #f5f3ff !important;
            color: #5b21b6 !important;
            border-color: #ddd6fe !important;
        }
        html:not(.dark) .bg-purple-500\/15,
        html:not(.dark) .bg-purple-500\/20 {
            background-color: #faf5ff !important;
            color: #6b21a8 !important;
            border-color: #e9d5ff !important;
        }
        html:not(.dark) .bg-blue-500\/15,
        html:not(.dark) .bg-blue-500\/20 {
            background-color: #eff6ff !important;
            color: #1e40af !important;
            border-color: #bfdbfe !important;
        }
        html:not(.dark) .bg-indigo-500\/15,
        html:not(.dark) .bg-indigo-500\/20 {
            background-color: #eef2ff !important;
            color: #3730a3 !important;
            border-color: #c7d2fe !important;
        }
        html:not(.dark) .bg-amber-500\/10,
        html:not(.dark) .bg-amber-500\/15,
        html:not(.dark) .bg-amber-500\/20 {
            background-color: #fffbeb !important;
            color: #92400e !important;
            border-color: #fde68a !important;
        }
        html:not(.dark) .bg-orange-500\/15,
        html:not(.dark) .bg-orange-500\/20 {
            background-color: #fff7ed !important;
            color: #9a3412 !important;
            border-color: #fed7aa !important;
        }
        html:not(.dark) .bg-rose-500\/5,
        html:not(.dark) .bg-rose-500\/10,
        html:not(.dark) .bg-rose-500\/15,
        html:not(.dark) .bg-rose-500\/20 {
            background-color: #fff1f2 !important;
            color: #9f1239 !important;
            border-color: #fecdd3 !important;
        }
        html:not(.dark) .bg-pink-500\/15,
        html:not(.dark) .bg-teal-500\/15,
        html:not(.dark) .bg-teal-500\/20 {
            background-color: #f0fdfa !important;
            color: #115e59 !important;
            border-color: #99f6e4 !important;
        }
        html:not(.dark) .bg-gold-500\/10,
        html:not(.dark) .bg-gold-500\/15,
        html:not(.dark) .bg-gold-500\/20 {
            background-color: #fefce8 !important;
            color: #854d0e !important;
            border-color: #fde68a !important;
        }

        /* Gold Gradient (Outside Dark Executive Banners) */
        html:not(.dark) .gold-gradient {
            background: linear-gradient(135deg, #92400e 0%, #b45309 50%, #78350f 100%) !important;
            -webkit-background-clip: text !important;
            -webkit-text-fill-color: transparent !important;
        }
    </style>
</head>
<body class="h-full flex flex-col font-sans bg-slate-950 text-slate-100 antialiased selection:bg-gold-500 selection:text-slate-950 transition-colors duration-200">
    <div class="flex h-screen overflow-hidden">
