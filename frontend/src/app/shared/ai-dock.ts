import { afterNextRender, Component, computed, ElementRef, inject, Injector, signal, viewChild } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AiChatApi, type ChatError, type ChatProvider, type ChatStatus, type ChatTool, type ChatTurn } from '../core/ai-chat';
import { LocaleService } from '../core/locale';
import { TRANSLATIONS } from '../../i18n/catalog';
import { Icon } from './icon';

type DockPart = { kind: 'text'; text: string } | { kind: 'tool'; name: ChatTool; path: string; ok: boolean };
interface DockTurn extends ChatTurn { provider?: ChatProvider; parts?: DockPart[]; notice?: 'stopped' | 'refusal' | 'max_tokens' | ChatError }

// Complete literal class strings per provider so Tailwind's source scan sees every utility.
const THEMES: Record<ChatProvider, { launcher: string; mark: string; header: string; user: string; send: string; focus: string; accent: string }> = {
  anthropic: {
    launcher: 'bg-orange-700 text-white shadow-orange-900/30 hover:bg-orange-800 focus-visible:outline-orange-700 dark:focus-visible:outline-orange-400',
    mark: 'bg-orange-700 text-white',
    header: 'border-orange-200 bg-orange-50 dark:border-orange-900/60 dark:bg-stone-900',
    user: 'bg-orange-700 text-white',
    send: 'bg-orange-700 text-white hover:bg-orange-800 focus-visible:outline-orange-700 dark:focus-visible:outline-orange-400',
    focus: 'focus:border-orange-700 focus:outline-orange-700 dark:focus:border-orange-400 dark:focus:outline-orange-400',
    accent: 'text-orange-800 dark:text-orange-300',
  },
  openai: {
    launcher: 'bg-zinc-900 text-white shadow-zinc-900/30 hover:bg-zinc-800 focus-visible:outline-zinc-900 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 dark:focus-visible:outline-white',
    mark: 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900',
    header: 'border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900',
    user: 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900',
    send: 'bg-zinc-900 text-white hover:bg-zinc-800 focus-visible:outline-zinc-900 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 dark:focus-visible:outline-white',
    focus: 'focus:border-zinc-900 focus:outline-zinc-900 dark:focus:border-white dark:focus:outline-white',
    accent: 'text-zinc-700 dark:text-zinc-300',
  },
};

// Brand marks: Claude's spark is tapered rays of uneven length; OpenAI's knot is three interlaced capsules.
const SPARK = [0, 32, 61, 95, 123, 150, 182, 212, 240, 272, 302, 330].map((angle, index) => ({ angle, length: index % 3 === 0 ? 10 : index % 3 === 1 ? 8 : 9 }));
const HISTORY_LIMIT = 40;
const PROVIDER_KEY = 'crm.aiDock.provider';

@Component({
  selector: 'crm-ai-dock',
  imports: [FormsModule, NgTemplateOutlet, RouterLink, Icon],
  templateUrl: './ai-dock.html',
  host: { class: 'contents' },
})
export class AiDock {
  private readonly api = inject(AiChatApi);
  private readonly locale = inject(LocaleService);
  private readonly injector = inject(Injector);
  protected readonly copy = computed(() => TRANSLATIONS[this.locale.language()].chat);
  protected readonly spark = SPARK;
  protected readonly knot = [0, 60, 120];
  protected readonly themes = THEMES;
  protected readonly suggestionKeys = ['reply', 'plan', 'explain'] as const;
  protected readonly open = signal(false);
  protected readonly statuses = signal<ChatStatus[] | null>(null);
  protected readonly selected = signal<ChatProvider | null>(this.remembered());
  protected readonly status = computed(() => {
    const statuses = this.statuses();
    if (!statuses) return null;
    return statuses.find(item => item.provider === this.selected()) ?? statuses.find(item => item.available) ?? statuses[0];
  });
  protected readonly statusFailed = signal(false);
  protected readonly turns = signal<DockTurn[]>([]);
  protected readonly streaming = signal(false);
  protected readonly provider = computed<ChatProvider>(() => this.status()?.provider ?? this.selected() ?? 'anthropic');
  protected readonly theme = computed(() => THEMES[this.provider()]);
  protected draft = '';
  private controller: AbortController | null = null;
  private readonly launcher = viewChild<ElementRef<HTMLButtonElement>>('launcher');
  private readonly input = viewChild<ElementRef<HTMLTextAreaElement>>('input');
  private readonly log = viewChild<ElementRef<HTMLElement>>('log');

  protected toggle(): void {
    if (this.open()) { this.close(); return; }
    this.open.set(true);
    this.loadStatus();
    afterNextRender(() => this.input()?.nativeElement.focus(), { injector: this.injector });
  }

  protected close(): void {
    this.open.set(false);
    this.launcher()?.nativeElement.focus();
  }

  protected choose(provider: ChatProvider): void {
    if (this.streaming()) return;
    this.selected.set(provider);
    try { localStorage.setItem(PROVIDER_KEY, provider); } catch { /* the choice simply isn't remembered */ }
  }

  protected newChat(): void {
    this.stop();
    this.turns.set([]);
    this.input()?.nativeElement.focus();
  }

  protected suggest(text: string): void {
    this.draft = text;
    void this.send();
  }

  protected keydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      void this.send();
    }
  }

  protected stop(): void {
    this.controller?.abort();
  }

  protected async send(): Promise<void> {
    const text = this.draft.trim();
    if (!text || this.streaming() || !this.status()?.available) return;
    this.draft = '';
    const history: ChatTurn[] = [...this.turns().filter(turn => turn.content), { role: 'user' as const, content: text }]
      .map(({ role, content }) => ({ role, content }));
    let start = Math.max(0, history.length - HISTORY_LIMIT);
    while (history[start]?.role !== 'user') start++;
    this.turns.update(turns => [...turns, { role: 'user', content: text }, { role: 'assistant', content: '', provider: this.provider(), parts: [] }]);
    this.streaming.set(true);
    this.scroll();
    this.controller = new AbortController();
    try {
      await this.api.send(this.provider(), history.slice(start), event => {
        if (event.type === 'delta') this.patch(turn => ({ ...turn, content: turn.content + event.text, parts: this.appendText(turn.parts ?? [], event.text) }));
        else if (event.type === 'tool') this.patch(turn => ({ ...turn, parts: [...(turn.parts ?? []), { kind: 'tool', name: event.name, path: event.path, ok: event.ok }] }));
        else if (event.type === 'error') this.patch(turn => ({ ...turn, notice: event.code }));
        else if (event.stop === 'refusal' || event.stop === 'max_tokens') this.patch(turn => ({ ...turn, notice: event.stop as 'refusal' | 'max_tokens' }));
        this.scroll();
      }, this.controller.signal);
    } catch {
      this.patch(turn => ({ ...turn, notice: this.controller?.signal.aborted ? 'stopped' : 'network' }));
    } finally {
      this.controller = null;
      this.streaming.set(false);
      this.input()?.nativeElement.focus();
    }
  }

  private appendText(parts: DockPart[], text: string): DockPart[] {
    const last = parts[parts.length - 1];
    return last?.kind === 'text' ? [...parts.slice(0, -1), { kind: 'text', text: last.text + text }] : [...parts, { kind: 'text', text: text.replace(/^\n+/, '') }];
  }

  private patch(change: (turn: DockTurn) => DockTurn): void {
    this.turns.update(turns => [...turns.slice(0, -1), change(turns[turns.length - 1])]);
  }

  private scroll(): void {
    afterNextRender(() => { const log = this.log()?.nativeElement; if (log) log.scrollTop = log.scrollHeight; }, { injector: this.injector });
  }

  private remembered(): ChatProvider | null {
    try {
      const value = localStorage.getItem(PROVIDER_KEY);
      return value === 'anthropic' || value === 'openai' ? value : null;
    } catch { return null; }
  }

  private loadStatus(): void {
    this.statusFailed.set(false);
    this.api.status().subscribe({ next: statuses => this.statuses.set(statuses), error: () => this.statusFailed.set(true) });
  }
}
