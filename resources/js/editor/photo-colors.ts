// Reads the six named colours of a photo (PLAN §7, mode `auto`). The server picks the main
// colour and the accent from them; the browser only measures. Loaded on demand, so the editor
// does not carry the quantizer until a photo is uploaded or the "Diseño" panel needs it.
export const SWATCHES = [
    'Vibrant',
    'Muted',
    'DarkVibrant',
    'DarkMuted',
    'LightVibrant',
    'LightMuted',
] as const;

export type PhotoPalette = Partial<
    Record<(typeof SWATCHES)[number], { hex: string; population: number }>
>;

type VibrantClass = typeof import('@vibrant/core').Vibrant;

let loading: Promise<VibrantClass> | null = null;

function vibrant(): Promise<VibrantClass> {
    loading ??= Promise.all([
        import('@vibrant/core'),
        import('@vibrant/image-browser'),
        import('@vibrant/quantizer-mmcq'),
        import('@vibrant/generator-default'),
    ]).then(([core, image, mmcq, generator]) => {
        const pipeline = new core.BasicPipeline().filter
            .register(
                'default',
                // Skip see-through and near-white pixels (paper, sky, flash glare).
                (r, g, b, a) => a >= 125 && !(r > 250 && g > 250 && b > 250),
            )
            .quantizer.register('mmcq', mmcq.MMCQ)
            .generator.register('default', generator.DefaultGenerator);

        core.Vibrant.use(pipeline);
        Object.assign(core.Vibrant.DefaultOpts, {
            ImageClass: image.BrowserImage,
            quantizer: 'mmcq',
            generators: ['default'],
            filters: ['default'],
        });

        return core.Vibrant;
    });

    return loading;
}

/** Null when the browser cannot read the photo; the photo still works, only without colours. */
export async function readPalette(
    source: Blob | string,
): Promise<PhotoPalette | null> {
    const url =
        typeof source === 'string' ? source : URL.createObjectURL(source);

    try {
        const Vibrant = await vibrant();
        const found = await Vibrant.from(url).maxColorCount(64).getPalette();
        const palette: PhotoPalette = {};

        SWATCHES.forEach((name) => {
            const swatch = found[name];

            if (swatch) {
                palette[name] = {
                    hex: swatch.hex.toUpperCase(),
                    population: Math.max(0, Math.round(swatch.population)),
                };
            }
        });

        return Object.keys(palette).length > 0 ? palette : null;
    } catch {
        return null;
    } finally {
        if (typeof source !== 'string') {
            URL.revokeObjectURL(url);
        }
    }
}
