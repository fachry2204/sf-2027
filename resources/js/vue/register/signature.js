// Turns a photo or scan of a signature into ink only: paper and shadows become transparent.
// A pixel is ink when it is clearly darker than its own surroundings, so uneven lighting does not matter.
// shortcut: expects dark ink on lighter paper; printed lines near the signature count as ink too.
export function extractInk(data, width, height) {
    const gray = new Float32Array(width * height);
    const sum = new Float64Array((width + 1) * (height + 1)); // integral image for fast local averages
    for (let y = 0; y < height; y++) {
        let row = 0;
        for (let x = 0; x < width; x++) {
            const i = y * width + x;
            gray[i] = 0.299 * data[i * 4] + 0.587 * data[i * 4 + 1] + 0.114 * data[i * 4 + 2];
            row += gray[i];
            sum[(y + 1) * (width + 1) + x + 1] = sum[y * (width + 1) + x + 1] + row;
        }
    }
    const radius = Math.max(8, Math.round(Math.max(width, height) / 24));
    const dark = new Float32Array(width * height);
    for (let y = 0; y < height; y++) {
        const top = Math.max(0, y - radius), bottom = Math.min(height, y + radius + 1);
        for (let x = 0; x < width; x++) {
            const left = Math.max(0, x - radius), right = Math.min(width, x + radius + 1);
            const mean = (sum[bottom * (width + 1) + right] - sum[top * (width + 1) + right] - sum[bottom * (width + 1) + left] + sum[top * (width + 1) + left]) / ((bottom - top) * (right - left));
            dark[y * width + x] = mean - gray[y * width + x];
        }
    }
    const ink = new Uint8ClampedArray(width * height * 4);
    let x0 = width, y0 = height, x1 = -1, y1 = -1, count = 0;
    for (let y = 1; y < height - 1; y++) {
        for (let x = 1; x < width - 1; x++) {
            const i = y * width + x;
            if (dark[i] < 22) continue;
            let neighbours = 0; // lone specks of paper grain are not part of the signature
            for (const step of [-width - 1, -width, -width + 1, -1, 1, width - 1, width, width + 1]) if (dark[i + step] >= 22) neighbours++;
            if (neighbours < 3) continue;
            ink.set([23, 32, 43, Math.min(255, dark[i] * 6)], i * 4);
            x0 = Math.min(x0, x); y0 = Math.min(y0, y); x1 = Math.max(x1, x); y1 = Math.max(y1, y); count++;
        }
    }
    return count < 30 ? null : { ink, box: { x: x0, y: y0, width: x1 - x0 + 1, height: y1 - y0 + 1 } };
}
