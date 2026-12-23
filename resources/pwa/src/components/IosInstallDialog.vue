<script setup>
import { ref } from 'vue';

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
        aria-labelledby="ios-install-title"
        closedby="any"
        class="m-auto w-[min(92vw,26rem)] rounded-3xl border border-border bg-surface p-0 text-text shadow-soft"
        @close="onDialogClose"
        @click="onBackdropClick"
    >
        <div class="p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-primary">
                        Instalar en iPhone o iPad
                    </p>
                    <h1 id="ios-install-title" class="mt-1 text-lg font-bold tracking-tight text-text">
                        Descargar app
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

            <p class="mt-3 text-sm leading-relaxed text-text/75">
                Para instalar esta aplicación en la pantalla de inicio de tu iPhone:
            </p>

            <ol class="mt-4 space-y-3">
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
