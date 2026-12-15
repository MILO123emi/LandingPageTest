export type DraftState = { count: number; changes: string[] };

/** The owner's own palette; the server stores it with readable accents. */
export type CustomPalette = {
    name: string;
    primary: string;
    accent: string;
    accent_2: string;
};

export type DesignChoice = {
    palette: string;
    manual: string | null;
    custom: CustomPalette | null;
    font: string;
    gradient: string;
    hero_light: string;
};

export type CoverPhoto = { id: number; url: string; has_colors: boolean };

/** What the server answers after the cover photo or its colours change. */
export type CoverUpdate = {
    cover: CoverPhoto | null;
    auto_swatch: string[] | null;
    tokens: Record<string, string> | null;
    choice: DesignChoice;
};

export type DesignOptions = {
    /** `swatch` is null for "De tus fotos" while the cover photo has no colours yet. */
    palettes: { key: string; label: string; swatch: string[] | null }[];
    cover: CoverPhoto | null;
    fonts: {
        key: string;
        label: string;
        head: string;
        body: string;
        weight: number;
    }[];
    gradients: { key: string; label: string; css: string }[];
    lights: { key: string; label: string; filter: string }[];
    choice: DesignChoice;
};

export type EditorConfig = {
    site: string;
    publicUrl: string;
    storageKey: string;
    csrf: string;
    urls: {
        field: string;
        state: string;
        publish: string;
        discard: string;
        history: string;
        /** The revision id replaces `__ID__`. */
        restore: string;
        media: string;
        order: string;
        visibility: string;
        items: string;
        products: string;
        product: string;
        categories: string;
        category: string;
        categoryMove: string;
        theme: string;
        /** The photo id replaces `__ID__`. */
        mediaColors: string;
        mediaDestroy: string;
    };
    design: DesignOptions;
    catalog: {
        categories: { id: number; name: string }[];
        catalogUrl: string;
        defaultUnit: string | null;
    };
    state: DraftState;
};
