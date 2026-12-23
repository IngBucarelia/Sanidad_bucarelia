<script setup>
import { ref } from 'vue';
import { loginWithApi, fetchCurrentUser, ApiError } from '../services/api';
import AppBrandIcon from './AppBrandIcon.vue';

const props = defineProps({
    appName: {
        type: String,
        default: 'Sanidad Bucarelia',
    },
    isOnline: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['authenticated']);

const email = ref('');
const password = ref('');
const showPassword = ref(false);
const loading = ref(false);
const errorMessage = ref('');
const fieldErrors = ref({});

async function handleSubmit() {
    errorMessage.value = '';
    fieldErrors.value = {};

    if (!props.isOnline) {
        errorMessage.value = 'Necesitas conexión a internet para iniciar sesión por primera vez.';
        return;
    }

    loading.value = true;

    try {
        const loginData = await loginWithApi({
            email: email.value,
            password: password.value,
        });

        const token = loginData?.token;

        if (!token) {
            throw new ApiError('El servidor no devolvió un token válido.');
        }

        const user = await fetchCurrentUser(token);

        emit('authenticated', { token, user });
    } catch (error) {
        if (error instanceof ApiError) {
            errorMessage.value = error.message;
            fieldErrors.value = error.errors || {};
        } else {
            errorMessage.value = 'No se pudo iniciar sesión. Intenta nuevamente.';
        }
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-md flex-col justify-center">
        <div class="overflow-hidden rounded-3xl border border-border bg-surface shadow-soft">
            <div class="bg-linear-to-br from-sidebar via-primary to-primary-light px-6 py-7 text-white">
                <AppBrandIcon :app-name="appName" dark />
                <h1 class="mt-5 text-2xl font-bold tracking-tight">Iniciar sesión</h1>
                <p class="mt-1.5 text-sm text-white/75">
                    Accede con tu cuenta para descargar tus proyectos y trabajar sin conexión.
                </p>
            </div>

            <form class="space-y-4 p-6" @submit.prevent="handleSubmit">
                <div
                    v-if="!isOnline"
                    role="status"
                    class="rounded-2xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm text-text"
                >
                    Estás sin conexión. Conéctate a internet para iniciar sesión por primera vez.
                </div>

                <div
                    v-if="errorMessage"
                    role="alert"
                    class="rounded-2xl border border-danger/25 bg-danger/10 px-4 py-3 text-sm font-medium text-danger"
                >
                    {{ errorMessage }}
                </div>

                <div>
                    <label for="pwa-email" class="mb-1.5 block text-sm font-semibold text-text">
                        Correo electrónico
                    </label>
                    <input
                        id="pwa-email"
                        v-model="email"
                        type="email"
                        name="email"
                        autocomplete="username"
                        spellcheck="false"
                        enterkeyhint="next"
                        required
                        placeholder="tu-correo@ejemplo.com"
                        class="w-full rounded-2xl border border-border bg-background/40 px-4 py-3 text-sm text-text placeholder:text-text/40 transition focus:border-primary focus:bg-surface focus:outline-none focus:ring-2 focus:ring-primary/20"
                    />
                    <p v-if="fieldErrors.email?.[0]" class="mt-1.5 text-xs font-medium text-danger">
                        {{ fieldErrors.email[0] }}
                    </p>
                </div>

                <div>
                    <label for="pwa-password" class="mb-1.5 block text-sm font-semibold text-text">
                        Contraseña
                    </label>
                    <div class="relative">
                        <input
                            id="pwa-password"
                            v-model="password"
                            :type="showPassword ? 'text' : 'password'"
                            name="password"
                            autocomplete="current-password"
                            enterkeyhint="done"
                            required
                            placeholder="Tu contraseña"
                            class="w-full rounded-2xl border border-border bg-background/40 py-3 pl-4 pr-20 text-sm text-text placeholder:text-text/40 transition focus:border-primary focus:bg-surface focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        <button
                            type="button"
                            class="absolute inset-y-1.5 right-1.5 rounded-xl px-3 text-xs font-semibold text-primary transition hover:bg-primary/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
                            :aria-pressed="showPassword"
                            @click="showPassword = !showPassword"
                        >
                            {{ showPassword ? 'Ocultar' : 'Mostrar' }}
                        </button>
                    </div>
                    <p v-if="fieldErrors.password?.[0]" class="mt-1.5 text-xs font-medium text-danger">
                        {{ fieldErrors.password[0] }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="loading || !isOnline"
                    class="flex w-full items-center justify-center gap-2 rounded-2xl bg-primary px-4 py-3.5 text-sm font-semibold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <svg
                        v-if="loading"
                        class="h-4 w-4 animate-spin"
                        viewBox="0 0 24 24"
                        fill="none"
                        aria-hidden="true"
                    >
                        <circle
                            class="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            stroke-width="4"
                        />
                        <path
                            class="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"
                        />
                    </svg>
                    <span>{{ loading ? 'Ingresando...' : 'Iniciar sesión' }}</span>
                </button>
            </form>
        </div>

        <p class="mt-4 text-center text-xs text-text/55">
            Después de la primera descarga, podrás abrir la app sin conexión.
        </p>
    </div>
</template>
