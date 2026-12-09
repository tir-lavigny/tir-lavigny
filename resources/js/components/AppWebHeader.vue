<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import {
    NavigationMenu,
    NavigationMenuContent,
    NavigationMenuItem,
    NavigationMenuList,
    NavigationMenuTrigger,
    navigationMenuTriggerStyle,
} from '@/components/ui/navigation-menu';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import { getInitials } from '@/composables/useInitials';
import { useWebNavigation } from '@/composables/useWebNavigation';
import type { NavItem, SharedData, WebNavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown, LayoutDashboard, Menu, Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';

const page = usePage<SharedData>();
const auth = computed(() => page.props.auth);

const { primaryItems, ctaItems, isItemActive } = useWebNavigation();
const mobileNavItems = computed<WebNavItem[]>(() => [...primaryItems.value, ...ctaItems.value]);

const activeLinkClass = (item: WebNavItem) => (isItemActive(item) ? 'text-neutral-900 bg-neutral-100 dark:bg-neutral-800 dark:text-neutral-100' : '');

const desktopActiveClass = (item: WebNavItem) => (isItemActive(item) ? 'text-neutral-900 dark:text-neutral-100' : '');

const { appearance, updateAppearance } = useAppearance();
const handleToggleAppearance = () => updateAppearance(appearance.value === 'light' ? 'dark' : 'light');

const rightNavItems: NavItem[] = [
    {
        title: 'Tableau de bord',
        href: 'dashboard',
        icon: LayoutDashboard,
    },
];
</script>

<template>
    <div class="bg-background fixed top-0 z-50 w-full border-b print:hidden">
        <div class="border-sidebar-border/80 border-b">
            <div class="mx-auto flex h-16 items-center px-4 md:max-w-7xl">
                <!-- Mobile Menu -->
                <div class="lg:hidden">
                    <Sheet>
                        <SheetTrigger :as-child="true">
                            <Button variant="ghost" size="icon" class="mr-2 h-9 w-9" aria-label="Ouvrir le menu">
                                <Menu class="h-5 w-5" />
                            </Button>
                        </SheetTrigger>
                        <SheetContent side="left" class="w-[300px] p-6">
                            <SheetTitle class="sr-only">Menu de navigation</SheetTitle>
                            <SheetDescription class="sr-only">Menu de navigation mobile</SheetDescription>
                            <SheetHeader class="flex justify-start text-left">
                                <AppLogoIcon class="size-6 fill-current text-black dark:text-white" />
                            </SheetHeader>
                            <div class="flex h-full flex-1 flex-col justify-between space-y-4 py-6">
                                <nav class="-mx-3 space-y-1">
                                    <template v-for="item in mobileNavItems" :key="item.title">
                                        <Collapsible v-if="item.children" :default-open="isItemActive(item)" class="space-y-1">
                                            <CollapsibleTrigger
                                                class="group hover:bg-accent flex w-full items-center gap-x-3 rounded-lg px-3 py-2 text-sm font-medium"
                                            >
                                                <component v-if="item.icon" :is="item.icon" class="h-5 w-5" />
                                                <span class="flex-1 text-left">{{ item.title }}</span>
                                                <ChevronDown class="h-4 w-4 transition-transform group-data-[state=open]:rotate-180" />
                                            </CollapsibleTrigger>
                                            <CollapsibleContent class="space-y-1 pl-11">
                                                <template v-for="child in item.children" :key="child.title">
                                                    <Link
                                                        v-if="child.href"
                                                        :href="route(child.href)"
                                                        class="hover:bg-accent block rounded-lg px-3 py-2 text-sm font-medium"
                                                        :class="activeLinkClass(child)"
                                                    >
                                                        {{ child.title }}
                                                    </Link>
                                                </template>
                                            </CollapsibleContent>
                                        </Collapsible>
                                        <Link
                                            v-else-if="item.href"
                                            :href="route(item.href)"
                                            class="hover:bg-accent flex items-center gap-x-3 rounded-lg px-3 py-2 text-sm font-medium"
                                            :class="activeLinkClass(item)"
                                        >
                                            <component v-if="item.icon" :is="item.icon" class="h-5 w-5" />
                                            {{ item.title }}
                                        </Link>
                                    </template>
                                </nav>
                                <div class="flex flex-col space-y-4">
                                    <Link
                                        v-for="item in rightNavItems"
                                        :key="item.title"
                                        :href="route(item.href)"
                                        class="flex items-center space-x-2 text-sm font-medium"
                                    >
                                        <component v-if="item.icon" :is="item.icon" class="h-5 w-5" />
                                        <span>{{ item.title }}</span>
                                    </Link>
                                </div>
                            </div>
                        </SheetContent>
                    </Sheet>
                </div>

                <Link data-testid="site-logo" :href="route('home')" class="flex items-center gap-x-2">
                    <AppLogo />
                </Link>

                <!-- Desktop Menu -->
                <div class="hidden h-full lg:flex lg:flex-1">
                    <NavigationMenu class="ml-10 flex h-full items-stretch">
                        <NavigationMenuList class="flex h-full items-stretch space-x-2">
                            <NavigationMenuItem v-for="item in primaryItems" :key="item.title" class="relative flex h-full items-center">
                                <template v-if="item.children">
                                    <NavigationMenuTrigger :class="['h-9 px-3', desktopActiveClass(item)]">
                                        {{ item.title }}
                                    </NavigationMenuTrigger>
                                    <NavigationMenuContent>
                                        <ul class="grid w-60 gap-1">
                                            <li v-for="child in item.children" :key="child.title">
                                                <Link
                                                    v-if="child.href"
                                                    :href="route(child.href)"
                                                    class="hover:bg-accent block rounded-md px-3 py-2 text-sm font-medium"
                                                    :class="activeLinkClass(child)"
                                                >
                                                    {{ child.title }}
                                                </Link>
                                            </li>
                                        </ul>
                                    </NavigationMenuContent>
                                </template>
                                <Link
                                    v-else-if="item.href"
                                    :href="route(item.href)"
                                    :class="[navigationMenuTriggerStyle(), desktopActiveClass(item), 'h-9 px-3']"
                                >
                                    {{ item.title }}
                                </Link>
                                <div
                                    v-if="isItemActive(item)"
                                    class="absolute bottom-0 left-0 h-0.5 w-full translate-y-px bg-black dark:bg-white"
                                ></div>
                            </NavigationMenuItem>
                        </NavigationMenuList>
                    </NavigationMenu>
                </div>

                <div class="ml-auto flex items-center space-x-2">
                    <Button v-for="item in ctaItems" :key="item.title" as-child size="sm" class="hidden lg:inline-flex">
                        <Link v-if="item.href" :href="route(item.href)">{{ item.title }}</Link>
                    </Button>

                    <div class="relative flex items-center space-x-1">
                        <TooltipProvider :delay-duration="0">
                            <Tooltip>
                                <TooltipTrigger>
                                    <Button variant="ghost" size="icon" class="group h-9 w-9 cursor-pointer" @click="handleToggleAppearance()">
                                        <Sun
                                            class="size-5 scale-100 rotate-0 opacity-80 transition-all duration-500 group-hover:opacity-100 dark:scale-0 dark:-rotate-90"
                                        />
                                        <Moon
                                            class="absolute size-5 scale-0 rotate-90 opacity-80 transition-all duration-500 group-hover:opacity-100 dark:scale-100 dark:rotate-0"
                                        />
                                        <span class="sr-only">Changer le thème</span>
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>Changer le thème</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>

                        <div class="hidden space-x-1 lg:flex">
                            <template v-for="item in rightNavItems" :key="item.title">
                                <TooltipProvider :delay-duration="0">
                                    <Tooltip>
                                        <TooltipTrigger>
                                            <Button variant="ghost" size="icon" as-child class="group h-9 w-9 cursor-pointer">
                                                <Link :href="route(item.href)">
                                                    <span class="sr-only">{{ item.title }}</span>
                                                    <component :is="item.icon" class="size-5 opacity-80 group-hover:opacity-100" />
                                                </Link>
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            <p>{{ item.title }}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </template>
                        </div>
                    </div>

                    <DropdownMenu v-if="auth.user">
                        <DropdownMenuTrigger :as-child="true">
                            <Button
                                variant="ghost"
                                size="icon"
                                class="focus-within:ring-primary relative size-10 w-auto rounded-full p-1 focus-within:ring-2"
                            >
                                <Avatar class="size-8 overflow-hidden rounded-full">
                                    <AvatarImage v-if="auth.user.avatar" :src="auth.user.avatar" :alt="auth.user.name" />
                                    <AvatarFallback class="rounded-lg bg-neutral-200 font-semibold text-black dark:bg-neutral-700 dark:text-white">
                                        {{ getInitials(auth.user?.name) }}
                                    </AvatarFallback>
                                </Avatar>
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <UserMenuContent :user="auth.user" />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>
    </div>
</template>
