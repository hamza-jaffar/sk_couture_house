export interface SlideBanner {
    id: number;
    title: string | null;
    subtitle: string | null;
    description: string | null;
    media_type: 'image' | 'video';
    media_url: string | null;
    button_text: string | null;
    button_url: string | null;
    secondary_button_text: string | null;
    secondary_button_url: string | null;
    text_position: 'left' | 'center' | 'right';
    text_color: 'light' | 'dark';
    sort_order: number;
}
