@props(['title' => 'Dashboard'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-800 antialiased">
<div class="min-h-screen lg:flex">
    <aside id="sidebar" class="hidden border-r border-slate-200 bg-white p-5 lg:fixed lg:inset-y-0 lg:flex lg:w-64 lg:flex-col" aria-label="Main navigation">
        <a href="{{ route('dashboard') }}" class="mb-12 flex items-center gap-3 px-2 py-2 text-xl font-bold tracking-tight"><span class="rounded-xl bg-blue-600 p-2 text-white"><x-icon name="box" /></span>logistika<span class="text-blue-600">.</span></a>
        <p class="mb-3 px-3 text-[10px] font-bold tracking-[.18em] text-slate-400">WORKSPACE</p>
        <nav class="space-y-1">
            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'nav-active' : '' }}"><x-icon name="dashboard" /> Dashboard</a>
            @foreach(['products'=>'Products','cargo'=>'Cargo Receiving','inventory'=>'Inventory','orders'=>'Orders','picking'=>'Picking','dispatch'=>'Dispatch','inspections'=>'Inspections','scan'=>'QR Scanner','sensors'=>'Sensors'] as $module=>$label)
            <a href="{{ route($module.'.index') }}" class="nav-link {{ request()->routeIs($module.'.*') ? 'nav-active' : '' }}"><x-icon name="box" />{{ $label }}</a>
            @endforeach
            @if(auth()->user()->isAdministrator())
            <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'nav-active' : '' }}"><x-icon name="users" /> Users</a>
            @endif
        </nav>
        <div class="mt-auto pt-8"><div class="rounded-xl border border-blue-100 bg-blue-50 p-4"><p class="text-xs font-bold text-blue-700">WAREHOUSE MVP</p><p class="mt-1 text-sm font-semibold">Warehouse operations</p><p class="mt-1 text-xs leading-5 text-slate-500">Receive, reserve, pick and dispatch.</p></div></div>
    </aside>
    <div class="min-w-0 flex-1 lg:ml-64">
        <header class="flex min-h-20 items-center justify-between gap-4 border-b border-slate-200 bg-white px-5 sm:px-9">
            <div class="flex items-center gap-4"><button type="button" id="navigation-toggle" class="rounded-lg p-2 hover:bg-slate-100 lg:hidden" aria-controls="sidebar" aria-expanded="false" aria-label="Toggle navigation"><x-icon name="menu" /></button><h1 class="text-lg font-semibold">{{ $title }}</h1></div>
            <details class="relative"><summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg p-2 hover:bg-slate-50"><span class="flex size-9 items-center justify-center rounded-full bg-blue-100 text-sm font-bold text-blue-700">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span class="hidden sm:block"><span class="block text-sm font-semibold">{{ auth()->user()->name }}</span><span class="block text-xs text-slate-500">{{ auth()->user()->roleLabel() }}</span></span><span class="text-slate-400" aria-hidden="true">⌄</span><span class="sr-only">Account menu</span></summary>
            <div class="absolute right-0 z-20 mt-2 w-56 rounded-xl border border-slate-200 bg-white p-2 shadow-lg"><a href="{{ route('profile.edit') }}" class="nav-link">My account</a><form method="POST" action="{{ route('logout') }}">@csrf<button class="nav-link w-full text-left" type="submit"><x-icon name="logout" /> Log out</button></form></div></details>
        </header>
        <main class="mx-auto max-w-7xl px-5 py-8 sm:px-9 sm:py-10"><x-flash />{{ $slot }}</main>
        <footer class="mx-5 flex flex-wrap justify-between gap-2 border-t border-slate-200 py-5 text-xs text-slate-400 sm:mx-9"><span>Logistika · Warehouse Management</span><span>Phases 1–6 / Demonstration</span></footer>
    </div>
</div>
</body>
</html>
