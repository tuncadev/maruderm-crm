import { DOCUMENT } from '@angular/common';
import { afterNextRender, Directive, ElementRef, inject, signal } from '@angular/core';

const gradients = new Map<string, string | null>();
const SAMPLE_SIZE = 24;

@Directive({
  selector: 'img[crmAvatarBackground]',
  host: {
    class: '[background-image:var(--avatar-background,none)]',
    '[style.--avatar-background]': 'background()',
    '(load)': 'sample()',
    '(error)': 'background.set(null)',
  },
})
export class AvatarBackground {
  protected readonly background = signal<string | null>(null);
  private readonly image = inject<ElementRef<HTMLImageElement>>(ElementRef).nativeElement;
  private readonly document = inject(DOCUMENT);

  constructor() {
    // The load event may have fired already for a cached image.
    afterNextRender(() => this.sample());
  }

  protected sample(): void {
    const image = this.image;
    if (!image.complete || !image.naturalWidth) return;
    const source = image.currentSrc || image.src;
    this.background.set(null);
    try {
      // Avatar pixels stay in this browser; do not fetch or sample remote images.
      if (new URL(source, this.document.baseURI).origin !== this.document.location.origin) return;
      if (gradients.has(source)) {
        this.background.set(gradients.get(source) || null);
        return;
      }
      const canvas = this.document.createElement('canvas');
      canvas.width = canvas.height = SAMPLE_SIZE;
      const context = canvas.getContext('2d', { willReadFrequently: true });
      if (!context) return;
      context.drawImage(image, 0, 0, SAMPLE_SIZE, SAMPLE_SIZE);
      const pixels = context.getImageData(0, 0, SAMPLE_SIZE, SAMPLE_SIZE).data;
      const bins = new Map<number, { weight: number; red: number; green: number; blue: number }>();
      for (let index = 0; index < pixels.length; index += 4) {
        const alpha = pixels[index + 3] / 255;
        if (alpha < .1) continue;
        const red = pixels[index], green = pixels[index + 1], blue = pixels[index + 2];
        const key = ((red >> 5) << 6) | ((green >> 5) << 3) | (blue >> 5);
        const bin = bins.get(key) || { weight: 0, red: 0, green: 0, blue: 0 };
        bin.weight += alpha;
        bin.red += red * alpha; bin.green += green * alpha; bin.blue += blue * alpha;
        bins.set(key, bin);
      }
      const dominant = [...bins.values()].sort((a, b) => b.weight - a.weight)[0];
      let gradient: string | null = null;
      if (dominant) {
        const color = [dominant.red, dominant.green, dominant.blue].map(value => Math.round(value / dominant.weight));
        const light = color.map(value => Math.round(value + (255 - value) * .08));
        const dark = color.map(value => Math.round(value * .9));
        gradient = `linear-gradient(145deg, rgb(${light.join(' ')}), rgb(${color.join(' ')}) 55%, rgb(${dark.join(' ')}))`;
      }
      // Reuse results across headers/tables without retaining an unbounded history.
      if (gradients.size >= 128) gradients.delete(gradients.keys().next().value!);
      gradients.set(source, gradient);
      this.background.set(gradient);
    } catch {
      // Canvas restrictions or unreadable pixels keep the normal theme background.
      this.background.set(null);
    }
  }
}
