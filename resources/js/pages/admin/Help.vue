<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ExternalLink, Lightbulb } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import dashboard from '@/actions/App/Http/Controllers/Admin/AdminHomeController';
import { help } from '@/routes/admin';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Tus tiendas', href: dashboard() },
            { title: 'Ayuda', href: help() },
        ],
    },
});

const page = usePage();
const site = computed(() => page.props.currentSite);

type Shot = { src: string; alt: string; width: number; height: number };
type Guide = { id: string; title: string; steps: string[]; note?: string; shots: Shot[] };

// Screenshots come from the demo store (public/guide), never from a real one.
const guides: Guide[] = [
    {
        id: 'entrar',
        title: 'Entrar a editar tu tienda',
        steps: [
            'Abrí tu tienda con el botón «Ver sitio» del panel.',
            'Abajo aparece una barra negra con el nombre de tu tienda. Solo vos la ves.',
            'Tocá «Editar».',
        ],
        shots: [{ src: '/guide/editar.webp', alt: 'Barra negra abajo de la página con el nombre de la tienda y el botón azul «Editar».', width: 780, height: 680 }],
    },
    {
        id: 'texto',
        title: 'Cambiar un texto',
        steps: [
            'Los textos que podés cambiar tienen una línea punteada alrededor.',
            'Tocá el texto y escribí.',
            'Se guarda solo. Abajo vas a ver «1 cambio sin publicar».',
        ],
        note: 'Tus clientes no ven nada hasta que tocás «Publicar».',
        shots: [{ src: '/guide/texto.webp', alt: 'Subtítulo de la portada cambiado y, abajo, el aviso «1 cambio sin publicar».', width: 780, height: 748 }],
    },
    {
        id: 'foto',
        title: 'Cambiar una foto',
        steps: [
            'Tocá «Cambiar foto», arriba de la foto.',
            'Tocá «Subir foto del celular» o elegí una de «Fotos de la tienda».',
            'Tocá la parte más importante de la foto, para que nunca se corte.',
            'Tocá «Usar esta foto».',
        ],
        shots: [{ src: '/guide/foto.webp', alt: 'Ventana «Cambiar foto» con el botón «Subir foto del celular» y las fotos de la tienda.', width: 780, height: 648 }],
    },
    {
        id: 'producto',
        title: 'Agregar un producto',
        steps: [
            'Sin estar editando, tocá «Ver productos» para ir al catálogo.',
            'En la barra negra, tocá «Editar». Después tocá «Agregar producto».',
            'Escribí el nombre, el precio y la categoría. Si no querés mostrar precio, dejalo vacío.',
            'Tocá «Agregar foto» y después «Guardar».',
        ],
        note: 'Para cambiar un producto que ya existe, tocá «Editar» encima de su foto.',
        shots: [
            { src: '/guide/catalogo.webp', alt: 'Catálogo en modo edición con la tarjeta «Agregar producto».', width: 780, height: 1300 },
            { src: '/guide/producto.webp', alt: 'Formulario «Nuevo producto» con foto, nombre, precio, unidad y categoría.', width: 780, height: 1548 },
        ],
    },
    {
        id: 'publicar',
        title: 'Publicar',
        steps: [
            'Cuando termines, tocá el botón azul «Publicar».',
            'Revisá la lista de lo que cambió y tocá «Publicar ahora».',
            'Listo: tus clientes ya lo ven.',
        ],
        note: '«Vista previa» te muestra la página como la verán tus clientes, sin publicar.',
        shots: [{ src: '/guide/publicar.webp', alt: 'Ventana «¿Publicar los cambios?» con el botón «Publicar ahora».', width: 780, height: 528 }],
    },
    {
        id: 'deshacer',
        title: 'Si algo salió mal',
        steps: [
            'Tocá «···», al lado de «Publicar».',
            'Antes de publicar: «Descartar cambios» deja la página como la ven tus clientes.',
            'Después de publicar: en «Historial», tocá «Volver a esta versión» en una copia anterior. Después publicá.',
        ],
        shots: [
            { src: '/guide/menu.webp', alt: 'Menú con «Historial» y «Descartar cambios».', width: 780, height: 748 },
            { src: '/guide/historial.webp', alt: 'Historial con las versiones publicadas y el botón «Volver a esta versión».', width: 780, height: 1268 },
        ],
    },
];
</script>

<template>
    <Head title="Ayuda" />

    <div class="flex flex-col gap-8 p-4 md:p-6">
        <div class="flex flex-col gap-4">
            <Heading title="Cómo se hace" description="Guía corta para cambiar tu tienda desde el celular." />
            <Button v-if="site" as-child class="h-11 w-fit">
                <a :href="`${site.publicUrl}?edit=1`">Editar {{ site.name }}<ExternalLink class="size-4" aria-hidden="true" /></a>
            </Button>
        </div>

        <nav aria-label="Temas de la guía">
            <ul class="flex flex-wrap gap-2">
                <li v-for="guide in guides" :key="guide.id">
                    <a
                        :href="`#${guide.id}`"
                        class="inline-flex min-h-11 items-center rounded-full border bg-card px-4 text-sm font-medium transition-colors hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    >
                        {{ guide.title }}
                    </a>
                </li>
            </ul>
        </nav>

        <section
            v-for="(guide, index) in guides"
            :id="guide.id"
            :key="guide.id"
            :aria-labelledby="`${guide.id}-title`"
            class="grid scroll-mt-20 gap-6 rounded-2xl border bg-card p-5 md:grid-cols-[minmax(0,1fr)_auto] md:p-8"
        >
            <div class="flex flex-col gap-4">
                <h2 :id="`${guide.id}-title`" class="flex items-center gap-3 text-xl font-semibold tracking-tight">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm text-primary-foreground" aria-hidden="true">
                        {{ index + 1 }}
                    </span>
                    {{ guide.title }}
                </h2>
                <ol class="flex list-decimal flex-col gap-2 pl-5 text-base leading-relaxed marker:font-semibold marker:text-muted-foreground">
                    <li v-for="step in guide.steps" :key="step">{{ step }}</li>
                </ol>
                <p v-if="guide.note" class="flex gap-2 rounded-xl bg-muted p-3 text-sm leading-relaxed">
                    <Lightbulb class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    {{ guide.note }}
                </p>
            </div>
            <div class="flex flex-wrap items-start gap-4">
                <img
                    v-for="shot in guide.shots"
                    :key="shot.src"
                    :src="shot.src"
                    :alt="shot.alt"
                    :width="shot.width"
                    :height="shot.height"
                    loading="lazy"
                    decoding="async"
                    class="h-auto w-full max-w-60 rounded-2xl border shadow-sm"
                />
            </div>
        </section>
    </div>
</template>
