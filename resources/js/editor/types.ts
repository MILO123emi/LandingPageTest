export type DraftState = { count: number; changes: string[] };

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
    };
    catalog: {
        categories: { id: number; name: string }[];
        catalogUrl: string;
        defaultUnit: string | null;
    };
    state: DraftState;
};
