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
    };
    state: DraftState;
};
