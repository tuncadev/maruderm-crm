import { DOCUMENT } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { afterNextRender, Injector, Component, computed, effect, inject, input, signal, OnDestroy } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { MarketplacesApi, type MarketConnection, type MarketConnectionInput, type MarketResource, type PromProfile } from '../../core/marketplaces';
import { ConnectionsHealth } from '../../core/connections';
import { LocaleService } from '../../core/locale';
import { TRANSLATIONS } from '../../../i18n/catalog';

@Component({selector:'crm-prom-settings',imports:[FormsModule,RouterLink],templateUrl:'./prom.html',host: { class: 'block w-full text-zinc-900 dark:text-zinc-100' }})
export class PromSettings implements OnDestroy {
  private readonly api=inject(MarketplacesApi);private readonly locale=inject(LocaleService);private readonly document=inject(DOCUMENT);private readonly injector=inject(Injector);private readonly connections=inject(ConnectionsHealth);
  protected readonly copy=computed(()=>TRANSLATIONS[this.locale.language()].marketplace);
  protected readonly data=signal<PromProfile|null>(null);protected readonly section=signal('connections');protected readonly loading=signal(true);protected readonly busy=signal(false);
  protected readonly error=signal('');protected readonly notice=signal('');protected readonly selected=signal<MarketConnection|null>(null);
  protected readonly connectionDirty=signal(false);protected readonly docsDirty=signal(false);protected readonly editFields=signal<string[]>([]);
  protected readonly docsFields=['api','import'];protected readonly editingDocs=signal<string[]>([]);protected readonly kinds=['example','documentation','solution'];
  protected docs={api_documentation_url:'',import_documentation_url:'',revision:0};
  protected connection:MarketConnectionInput={client_label:'',seller_id:'',api_key:'',revision:0};
  protected reference={kind:'example',title:'',content:'',source_url:'',version:''};protected file:File|null=null;
  /** Rendered inside the Integrations hub panel: no page header. */
  readonly embedded=input(false);
  constructor(){const document=inject(DOCUMENT);effect(()=>{if(!this.embedded())document.title='Prom.ua | '+this.copy().title;});void this.load();}
  ngOnDestroy(){this.connection.api_key='';}
  protected async load(){this.loading.set(true);this.error.set('');try{await this.reload();}catch(e){this.fail(e);}finally{this.loading.set(false);}}
  private async reload(){const d=await firstValueFrom(this.api.get());this.data.set(d);if(!this.docsDirty())this.docs={api_documentation_url:d.apiDocumentationUrl,import_documentation_url:d.importDocumentationUrl,revision:d.revision};}
  protected status(value:string){return this.copy().states[value as 'connected'|'partial'|'rejected'|'unavailable'|'not_tested'|'available'|'forbidden'|'rate_limited'|'invalid_response'|'blocked'|'not_found'|'restricted'|'http_error'|'unreachable'|'redirect_limit'|'draft'|'approved'|'permissions_required']||value;}
  protected kind(value:string){return this.copy().kinds[value as 'example'|'documentation'|'solution'];}
  protected masked(value:string){return value.length>6?value.slice(0,3)+'••••••••'+value.slice(-3):'••••••••';}
  protected date(value:string){return new Intl.DateTimeFormat(this.locale.language(),{dateStyle:'medium',timeStyle:'short'}).format(new Date(value));}
  protected edit(item:MarketConnection|null){this.selected.set(item);this.connection={client_label:item?.clientLabel||'',seller_id:item?.sellerId||'',api_key:'',revision:item?.revision||0};this.connectionDirty.set(false);this.editFields.set([]);this.error.set('');this.notice.set('');}
  protected changed(){this.connectionDirty.set(true);this.notice.set('');}
  protected editField(field:string){this.editFields.update(f=>[...f,field]);this.focus('prom-'+field);}
  private focus(id:string){afterNextRender(()=>this.document.getElementById(id)?.focus(),{injector:this.injector});}
  protected editDoc(kind:string){this.editingDocs.update(items=>[...items,kind]);this.focus('doc-'+kind);}
  protected docUrl(kind:string){return kind==='api'?this.docs.api_documentation_url:this.docs.import_documentation_url;}
  protected setDoc(kind:string,value:string){if(kind==='api')this.docs.api_documentation_url=value;else this.docs.import_documentation_url=value;this.docsDirty.set(true);}
  protected discardDocs(){const d=this.data();if(d)this.docs={api_documentation_url:d.apiDocumentationUrl,import_documentation_url:d.importDocumentationUrl,revision:d.revision};this.docsDirty.set(false);this.editingDocs.set([]);}
  protected async saveConnection(){await this.run(async()=>{const item=await firstValueFrom(this.api.saveConnection(this.selected()?.id||null,this.connection));this.edit(item);await this.reload();this.notice.set(this.copy().saved);});}
  protected async removeKey(){const item=this.selected();if(!item)return;await this.run(async()=>{const data={...this.connection,api_key:'',remove_key:true};const updated=await firstValueFrom(this.api.saveConnection(item.id,data));this.edit(updated);await this.reload();this.notice.set(this.copy().keyRemoved);this.focus('prom-key');});}
  protected async testConnection(){const item=this.selected();if(!item)return;await this.run(async()=>{const updated=await firstValueFrom(this.api.test(item.id));this.selected.set(updated);await this.reload();this.notice.set(this.copy().testComplete+' '+this.status(updated.status));});}
  protected async saveDocs(){await this.run(async()=>{const d=await firstValueFrom(this.api.saveDocs(this.docs));this.docsDirty.set(false);this.editingDocs.set([]);this.data.set(d);this.docs={api_documentation_url:d.apiDocumentationUrl,import_documentation_url:d.importDocumentationUrl,revision:d.revision};this.notice.set(this.copy().saved);});}
  protected async checkUrl(kind:string){await this.run(async()=>{const result=await firstValueFrom(this.api.checkUrl(kind));await this.reload();this.notice.set(this.status(result.status)+(result.httpStatus?' · HTTP '+result.httpStatus:''));});}
  protected chooseFile(event:Event){const input=event.target as HTMLInputElement;this.file=input.files?.[0]||null;}
  protected async upload(){await this.run(async()=>{const body=new FormData();Object.entries(this.reference).forEach(([key,value])=>{if(value)body.append(key,value);});if(this.file)body.append('file',this.file);await firstValueFrom(this.api.resource(body));this.reference={kind:'example',title:'',content:'',source_url:'',version:''};this.file=null;const input=this.document.getElementById('prom-file') as HTMLInputElement|null;if(input)input.value='';await this.reload();this.notice.set(this.copy().draftSaved);});}
  protected async approve(item:MarketResource){await this.run(async()=>{await firstValueFrom(this.api.approve(item.id));await this.reload();this.notice.set(this.copy().approved);});}
  protected async archive(item:MarketResource){await this.run(async()=>{await firstValueFrom(this.api.archive(item.id));await this.reload();this.notice.set(this.copy().archived);});}
  private async run(action:()=>Promise<void>){this.busy.set(true);this.error.set('');this.notice.set('');try{await action();void this.connections.load();}catch(e){this.connection.api_key='';this.fail(e);}finally{this.busy.set(false);}}
  private fail(error:unknown){this.error.set(error instanceof HttpErrorResponse&&error.status===409?this.copy().conflict:error instanceof HttpErrorResponse&&error.status===422?this.copy().validationError:this.copy().requestError);}
}
