<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { Link, router } from '@inertiajs/vue3';
import { Toaster } from '@/components/ui/sonner';
import { dashboard, home, login, logout } from '@/routes';
import cart from '@/routes/cart';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */

// Igual que el menú del dashboard: al cerrar sesión se limpia la caché del cliente.
const handleLogout = () => {
    router.flushAll();
};
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center bg-[#FDFDFC] p-6 text-[#1b1b18] lg:p-8 dark:bg-[#0a0a0a] dark:text-[#EDEDEC]"
    >
        <header
            class="mb-6 flex w-full max-w-4xl items-center justify-between text-sm"
        >
            <Link
                :href="home()"
                class="group inline-flex items-center gap-1 text-base font-medium"
            >
                <!-- Flecha de volver al catálogo; en el catálogo no hay a dónde volver. -->
                <ChevronLeft
                    v-if="$page.component !== 'Catalog'"
                    class="size-4 transition-transform group-hover:-translate-x-0.5 motion-reduce:transition-none"
                    aria-hidden="true"
                    data-test="back-chevron"
                />
                {{ $page.props.name }}
            </Link>
            <nav class="flex items-center gap-4">
                <Link
                    :href="cart.show()"
                    class="inline-block rounded-sm border border-transparent px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                >
                    Carrito
                </Link>
                <template v-if="$page.props.auth.user">
                    <Link
                        :href="dashboard()"
                        class="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                    >
                        Dashboard
                    </Link>
                    <Link
                        :href="logout()"
                        as="button"
                        @click="handleLogout"
                        class="inline-block rounded-sm border border-transparent px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                        data-test="logout-button"
                    >
                        Cerrar sesión
                    </Link>
                </template>
                <template v-else>
                    <Link
                        :href="login()"
                        class="inline-block rounded-sm border border-transparent px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                    >
                        Log in
                    </Link>
                    <!-- @chisel-registration -->
                    <Link
                        :href="register()"
                        class="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                    >
                        Register
                    </Link>
                    <!-- @end-chisel-registration -->
                </template>
            </nav>
        </header>

        <main class="w-full max-w-4xl">
            <slot />
        </main>

        <Toaster />
    </div>
</template>
