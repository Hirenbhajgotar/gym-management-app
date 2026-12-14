export type Rgb = [number, number, number];

export function parseRgb(value: string): Rgb {
    const match = value.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
    if (!match) {
        throw new Error(`Unexpected CSS colour: ${value}`);
    }

    return [Number(match[1]), Number(match[2]), Number(match[3])];
}

export function luminance(colour: Rgb): number {
    const [red, green, blue] = colour.map((channel) => {
        const value = channel / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    }) as Rgb;

    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

export function contrastRatio(first: Rgb, second: Rgb): number {
    const a = luminance(first);
    const b = luminance(second);

    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}
