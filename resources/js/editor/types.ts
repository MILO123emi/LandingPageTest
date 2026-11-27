export type DraftState = { count: number; changes: string[] };

export type DesignChoice = {
    palette: string;
    manual: string | null;
    font: string;
    gradient: string;
    hero_light: string;
};

export type DesignOptions = {
    palettes: { key: string; label: string; swatch: string[] }[];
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
    };
    design: DesignOptions;
    catalog: {
        categories: { id: number; name: string }[];
        catalogUrl: string;
        defaultUnit: string | null;
    };
    state: DraftState;
};
