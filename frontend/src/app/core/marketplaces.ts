import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';

export interface MarketCheck { status: string; httpStatus: number | null; checkedAt: string; }
export interface MarketConnection { id: number; clientLabel: string; sellerId: string | null; hasKey: boolean; keyPreview: string | null; status: string; checks: Record<string,string>; checkedAt: string | null; revision: number; }
export interface MarketResource { id: number; kind: string; title: string; content: string | null; sourceUrl: string | null; version: string | null; filename: string | null; size: number | null; status: string; approvedAt: string | null; createdAt: string; downloadUrl: string | null; }
export interface PromProfile { provider: string; apiDocumentationUrl: string; importDocumentationUrl: string; ymlDocumentationUrl: string; revision: number; urlChecks: Record<string, MarketCheck>; connections: MarketConnection[]; resources: MarketResource[]; }
export interface MarketConnectionInput { client_label: string; seller_id: string; api_key: string; revision: number; remove_key?: boolean; }
@Injectable({ providedIn: 'root' })
export class MarketplacesApi {
  private readonly http=inject(HttpClient); private readonly auth=inject(Auth); private readonly router=inject(Router);
  private readonly base='/api/v1/marketplace-integrations/prom';
  get(){return this.http.get<PromProfile>(this.base).pipe(catchError(e=>this.fail(e)));}
  saveDocs(data: {api_documentation_url:string;import_documentation_url:string;revision:number}){return this.http.put<PromProfile>(this.base,data).pipe(catchError(e=>this.fail(e)));}
  checkUrl(kind:string){return this.http.post<MarketCheck>(this.base+'/check-url',{kind}).pipe(catchError(e=>this.fail(e)));}
  saveConnection(id:number|null,data:MarketConnectionInput){return (id?this.http.put<MarketConnection>(this.base+'/connections/'+id,data):this.http.post<MarketConnection>(this.base+'/connections',data)).pipe(catchError(e=>this.fail(e)));}
  test(id:number){return this.http.post<MarketConnection>(this.base+'/connections/'+id+'/test',{}).pipe(catchError(e=>this.fail(e)));}
  resource(data:FormData){return this.http.post<MarketResource>(this.base+'/resources',data).pipe(catchError(e=>this.fail(e)));}
  approve(id:number){return this.http.post<MarketResource>(this.base+'/resources/'+id+'/approve',{}).pipe(catchError(e=>this.fail(e)));}
  archive(id:number){return this.http.post(this.base+'/resources/'+id+'/archive',{}).pipe(catchError(e=>this.fail(e)));}
  private fail(error:HttpErrorResponse){if(error.status===401){this.auth.clear();void this.router.navigateByUrl('/login');}return throwError(()=>error);}
}
