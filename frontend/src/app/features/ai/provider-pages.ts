import { Component } from '@angular/core';
import { AiProviderSettings } from './provider-settings';

@Component({ selector: 'crm-openai-settings', imports: [AiProviderSettings], template: '<crm-ai-provider-settings provider="openai" />' })
export class OpenAiSettings {}

@Component({ selector: 'crm-anthropic-settings', imports: [AiProviderSettings], template: '<crm-ai-provider-settings provider="anthropic" />' })
export class AnthropicSettings {}

@Component({ selector: 'crm-gemini-settings', imports: [AiProviderSettings], template: '<crm-ai-provider-settings provider="gemini" />' })
export class GeminiSettings {}
