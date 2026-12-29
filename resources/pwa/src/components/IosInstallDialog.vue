<script setup>
import { ref } from 'vue';

defineProps({
    isIos: {
        type: Boolean,
        default: false,
    },
});

const dialogRef = ref(null);

function open() {
    if (dialogRef.value && !dialogRef.value.open) {
        dialogRef.value.showModal();
    }
}

function close() {
    if (dialogRef.value && dialogRef.value.open) {
        dialogRef.value.close();
    }
}

function onDialogClose() {
    if (dialogRef.value) {
        dialogRef.value.returnValue = '';
    }
}

function onBackdropClick(event) {
    if (!dialogRef.value) {
        return;
    }

    const rect = dialogRef.value.getBoundingClientRect();
    const outside =
        event.clientX < rect.left ||
        event.clientX > rect.right ||
        event.clientY < rect.top ||
        event.clientY > rect.bottom;

    if (outside) {
        close();
    }
}

defineExpose({ open, close });
</script>

<template>
    <dialog
        ref="dialogRef"
        aria-labelledby="install-app-title"
        closedby="any"
        class="m-auto w-[min(92vw,26rem)] rounded-3xl border border-border bg-surface p-0 text-text shadow-soft"
        @close="onDialogClose"
        @click="onBackdropClick"
    >
        <div class="p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">
                        {{ isIos ? 'Instalar en iPhone o iPad' : 'Instalar en Android' }}
                    </p>
                    <h1 id="install-app-title" class="mt-1 text-lg font-bold tracking-tight text-text">
                        Instalar aplicación
                    </h1>
                </div>

                <button
                    type="button"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-surface text-text/60 transition hover:bg-background hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                    aria-label="Cerrar instrucciones"
                    @click="close"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path
                            d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"
                        />
                    </svg>
                </button>
            </div>

            <p v-if="isIos" class="mt-3 text-sm leading-relaxed text-text/75">
                Para instalar esta aplicación en la pantalla de inicio de tu iPhone:
            </p>
            <p v-else class="mt-3 text-sm leading-relaxed text-text/75">
                Si tu navegador no mostró el aviso de instalación, puedes instalarla desde el menú de Chrome:
            </p>

            <ol v-if="isIos" class="mt-4 space-y-3">
                <li class="flex items-start gap-3 rounded-2xl border border-border bg-background/60 p-3.5">
                    <span
                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-white"
                    >
                        1
                    </span>
                    <div class="text-sm leading-snug">
                        <p class="font-semibold text-text">Toca «Compartir»</p>
                        <p class="mt-0.5 text-xs text-text/65">
                            En la barra inferior de Safari, busca el ícono del cuadrado con la flecha hacia arriba.
                        </p>
                    </div>
                </li>

                <li class="flex items-start gap-3 rounded-2xl border border-border bg-background/60 p-3.5">
                    <span
                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-white"
                    >
                        2
                    </span>
                    <div class="text-sm leading-snug">
                        <p class="font-semibold text-text">Elige «Agregar a pantalla de inicio»</p>
                        <p class="mt-0.5 text-xs text-text/65">
                            Desliza hacia abajo en el menú de compartir hasta ver esa opción y confírmala con
                            <strong>Agregar</strong>.
                        </p>
                    </div>
                </li>
            </ol>
            <ol v-else class="mt-4 space-y-3">
                <li class="flex items-start gap-3 rounded-2xl border border-border bg-background/60 p-3.5">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-white">
                        1
                    </span>
                    <div class="text-sm leading-snug">
                        <p class="font-semibold text-text">Abre el menú del navegador</p>
                        <p class="mt-0.5 text-xs text-text/65">Toca los tres puntos ubicados en la esquina de Chrome.</p>
                    </div>
                </li>
                <li class="flex items-start gap-3 rounded-2xl border border-border bg-background/60 p-3.5">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-white">
                        2
                    </span>
                    <div class="text-sm leading-snug">
                        <p class="font-semibold text-text">Elige «Instalar aplicación»</p>
                        <p class="mt-0.5 text-xs text-text/65">
                            También puede aparecer como «Agregar a pantalla principal». Confirma la instalación.
                        </p>
                    </div>
                </li>
            </ol>
            <p class="mt-4 text-xs leading-relaxed text-text/60">
                Después podrás abrir Sanidad Bucarelia desde el icono del celular, sin escribir nuevamente la dirección.
            </p>

            <form method="dialog" class="mt-6">
                <button
                    type="submit"
                    autofocus
                    class="w-full rounded-2xl bg-primary px-4 py-3 text-sm font-semibold text-white shadow-soft-sm transition hover:bg-primary-light focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                >
                    Entendido
                </button>
            </form>
        </div>
    </dialog>
</template>
