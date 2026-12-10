<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Shop')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @can('sell')
                        <flux:sidebar.item icon="shopping-cart" :href="route('sales.create')" :current="request()->routeIs('sales.create')" wire:navigate>
                            {{ __('New sale') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="receipt-percent" :href="route('sales.index')" :current="request()->routeIs('sales.index', 'sales.show')" wire:navigate>
                            {{ __('Sales') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('buy')
                        <flux:sidebar.item icon="truck" :href="route('purchases.index')" :current="request()->routeIs('purchases.*')" wire:navigate>
                            {{ __('Purchases') }}
                        </flux:sidebar.item>
                    @endcan
                    @can('view-cash-book')
                        <flux:sidebar.item icon="banknotes" :href="route('cash.index')" :current="request()->routeIs('cash.*')" wire:navigate>
                            {{ __('Cash book') }}
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @can('manage-catalog')
                    <flux:sidebar.group :heading="__('Catalog')" class="grid">
                        <flux:sidebar.item icon="cube" :href="route('products.index')" :current="request()->routeIs('products.index', 'products.create', 'products.edit', 'products.import')" wire:navigate>
                            {{ __('Products') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="calendar-days" :href="route('products.expiry')" :current="request()->routeIs('products.expiry')" wire:navigate>
                            {{ __('Expiry dates') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="tag" :href="route('categories.index')" :current="request()->routeIs('categories.*')" wire:navigate>
                            {{ __('Categories') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="users" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>
                            {{ __('Customers') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-storefront" :href="route('suppliers.index')" :current="request()->routeIs('suppliers.*')" wire:navigate>
                            {{ __('Suppliers') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('view-reports')
                    <flux:sidebar.group :heading="__('Reports')" class="grid">
                        <flux:sidebar.item icon="chart-bar" :href="route('reports.profit')" :current="request()->routeIs('reports.profit')" wire:navigate>
                            {{ __('Profit and loss') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="arrow-down-tray" :href="route('reports.receivables')" :current="request()->routeIs('reports.receivables')" wire:navigate>
                            {{ __('Customer debts') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="arrow-up-tray" :href="route('reports.payables')" :current="request()->routeIs('reports.payables')" wire:navigate>
                            {{ __('Supplier debts') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="presentation-chart-line" :href="route('reports.sales')" :current="request()->routeIs('reports.sales')" wire:navigate>
                            {{ __('Sales report') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="archive-box" :href="route('reports.stock')" :current="request()->routeIs('reports.stock', 'reports.stock-card')" wire:navigate>
                            {{ __('Stock') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @canany(['manage-users', 'manage-settings'])
                    <flux:sidebar.group :heading="__('Admin')" class="grid">
                        @can('manage-users')
                            <flux:sidebar.item icon="user-group" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>
                                {{ __('Staff accounts') }}
                            </flux:sidebar.item>
                        @endcan
                        @can('manage-settings')
                            <flux:sidebar.item icon="cog-6-tooth" :href="route('shop-settings')" :current="request()->routeIs('shop-settings')" wire:navigate>
                                {{ __('Shop details') }}
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcanany
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->username }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
