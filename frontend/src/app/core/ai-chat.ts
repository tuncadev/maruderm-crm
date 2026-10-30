import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import type { AiProvider } from './ai-integrations';

export type ChatRole = 'user' | 'assistant';
export interface ChatTurn { role: ChatRole; content: string }
export interface ChatStatus { provider: ChatProvider; available: boolean; model: string | null; instructionsApplied: boolean; fileTools: boolean }
export type ChatError = 'billing' | 'rejected' | 'rate_limited' | 'invalid_request' | 'unavailable' | 'network' | 'tool_limit';
export type ChatProvider = Extract<AiProvider, 'anthropic' | 'openai'>;
export type ChatTool = 'list_directory' | 'read_file' | 'search' | 'write_file' | 'edit_file';
export type ChatEvent = { type: 'delta'; text: string } | { type: 'tool'; name: ChatTool; path: string; ok: boolean } | { type: 'done'; stop: string } | { type: 'error'; code: ChatError };

@Injectable({ providedIn: 'root' })
export class AiChatApi {
  private readonly http = inject(HttpClient);
  private readonly base = '/api/v1/ai-chat';

  status() { return this.http.get<ChatStatus[]>(this.base); }

  // HttpClient buffers whole bodies, so the reply stream uses fetch with the same session cookie and XSRF header.
  async send(provider: ChatProvider, messages: ChatTurn[], onEvent: (event: ChatEvent) => void, signal: AbortSignal): Promise<void> {
    const token = document.cookie.split('; ').find(part => part.startsWith('XSRF-TOKEN='))?.slice(11);
    const response = await fetch(this.base, {
      method: 'POST', credentials: 'same-origin', signal,
      headers: { 'Content-Type': 'application/json', Accept: 'text/event-stream', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
      body: JSON.stringify({ provider, messages }),
    });
    if (!response.ok || !response.body) {
      onEvent({ type: 'error', code: response.status === 409 ? 'unavailable' : response.status === 422 ? 'invalid_request' : response.status === 429 ? 'rate_limited' : 'network' });
      return;
    }
    const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
    let buffer = '';
    for (;;) {
      const { value, done } = await reader.read();
      if (done) break;
      buffer += value;
      let end: number;
      while ((end = buffer.indexOf('\n\n')) >= 0) {
        const line = buffer.slice(0, end).trim();
        buffer = buffer.slice(end + 2);
        if (line.startsWith('data:')) onEvent(JSON.parse(line.slice(5)) as ChatEvent);
      }
    }
  }
}
