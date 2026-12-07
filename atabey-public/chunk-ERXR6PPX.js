import{$ as se,$a as fe,Aa as un,Ba as V,Ca as A,Cb as Vt,Da as E,Ea as cn,F as ve,Fa as Te,Fb as _n,Ga as Be,H as re,Ha as N,Hb as Cn,I as W,Ia as s,J as X,Ja as d,Jb as rt,Ka as Q,L,Lb as xn,Mb as Dn,N as _,Na as de,Nb as In,Oa as Je,Pa as Ce,Qa as k,R as K,Rb as Mn,S as J,Sa as m,T as ee,Ta as et,Tb as Sn,U as rn,Ua as tt,Ub as Nn,V as ke,Wb as Vn,X as we,Xb as at,Ya as pn,Za as gn,Zb as An,_ as B,_a as hn,_b as Re,a as U,aa as Qe,ab as fn,ac as En,b as z,ba as M,bb as G,c as Jt,cb as p,cc as At,da as an,db as b,dc as Fn,ea as he,eb as ae,ec as kn,f as en,fb as mn,fc as Et,ga as sn,gb as bn,ha as a,hb as Oe,i as tn,ia as _e,ib as O,ic as wn,ja as q,jb as Pe,ka as H,kb as yn,la as S,lb as c,mb as h,mc as st,n as nn,na as ln,nb as xe,oc as ne,pb as y,qa as te,qb as R,qc as Tn,ra as Y,sa as I,sc as ue,t as on,tc as Z,ua as dn,ub as nt,uc as j,va as le,vb as f,wa as D,wb as it,wc as Bn,xa as Ke,xb as ot,xc as On,yb as F,yc as Pn,zb as vn}from"./chunk-FPFTMEBY.js";var Wn=(()=>{class n{_renderer;_elementRef;onChange=e=>{};onTouched=()=>{};constructor(e,i){this._renderer=e,this._elementRef=i}setProperty(e,i){this._renderer.setProperty(this._elementRef.nativeElement,e,i)}registerOnTouched(e){this.onTouched=e}registerOnChange(e){this.onChange=e}setDisabledState(e){this.setProperty("disabled",e)}static \u0275fac=function(i){return new(i||n)(S(_e),S(he))};static \u0275dir=I({type:n})}return n})(),yt=(()=>{class n extends Wn{static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(n)))(o||n)}})();static \u0275dir=I({type:n,features:[D]})}return n})(),Ue=new L("");var Yi={provide:Ue,useExisting:re(()=>vt),multi:!0};function Zi(){let n=Vt()?Vt().getUserAgent():"";return/android (\d+)/.test(n.toLowerCase())}var Qi=new L(""),vt=(()=>{class n extends Wn{_compositionMode;_composing=!1;constructor(e,i,o){super(e,i),this._compositionMode=o,this._compositionMode==null&&(this._compositionMode=!Zi())}writeValue(e){let i=e??"";this.setProperty("value",i)}_handleInput(e){(!this._compositionMode||this._compositionMode&&!this._composing)&&this.onChange(e)}_compositionStart(){this._composing=!0}_compositionEnd(e){this._composing=!1,this._compositionMode&&this.onChange(e)}static \u0275fac=function(i){return new(i||n)(S(_e),S(he),S(Qi,8))};static \u0275dir=I({type:n,selectors:[["input","formControlName","",3,"type","checkbox",3,"ngNoCva",""],["textarea","formControlName","",3,"ngNoCva",""],["input","formControl","",3,"type","checkbox",3,"ngNoCva",""],["textarea","formControl","",3,"ngNoCva",""],["input","ngModel","",3,"type","checkbox",3,"ngNoCva",""],["textarea","ngModel","",3,"ngNoCva",""],["","ngDefaultControl",""]],hostBindings:function(i,o){i&1&&k("input",function(g){return o._handleInput(g.target.value)})("blur",function(){return o.onTouched()})("compositionstart",function(){return o._compositionStart()})("compositionend",function(g){return o._compositionEnd(g.target.value)})},standalone:!1,features:[O([Yi]),D]})}return n})();function Ot(n){return n==null||Pt(n)===0}function Pt(n){return n==null?null:Array.isArray(n)||typeof n=="string"?n.length:n instanceof Set?n.size:null}var Rt=new L(""),Xn=new L(""),Ki=/^(?=.{1,254}$)(?=.{1,64}@)[a-zA-Z0-9!#$%&'*+/=?^_`{|}~-]+(?:\.[a-zA-Z0-9!#$%&'*+/=?^_`{|}~-]+)*@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/,P=class{static min(t){return Ji(t)}static max(t){return eo(t)}static required(t){return Yn(t)}static requiredTrue(t){return to(t)}static email(t){return no(t)}static minLength(t){return io(t)}static maxLength(t){return oo(t)}static pattern(t){return ro(t)}static nullValidator(t){return ut()}static compose(t){return ti(t)}static composeAsync(t){return ii(t)}};function Ji(n){return t=>{if(t.value==null||n==null)return null;let e=parseFloat(t.value);return!isNaN(e)&&e<n?{min:{min:n,actual:t.value}}:null}}function eo(n){return t=>{if(t.value==null||n==null)return null;let e=parseFloat(t.value);return!isNaN(e)&&e>n?{max:{max:n,actual:t.value}}:null}}function Yn(n){return Ot(n.value)?{required:!0}:null}function to(n){return n.value===!0?null:{required:!0}}function no(n){return Ot(n.value)||Ki.test(n.value)?null:{email:!0}}function io(n){return t=>{let e=t.value?.length??Pt(t.value);return e===null||e===0?null:e<n?{minlength:{requiredLength:n,actualLength:e}}:null}}function oo(n){return t=>{let e=t.value?.length??Pt(t.value);return e!==null&&e>n?{maxlength:{requiredLength:n,actualLength:e}}:null}}function ro(n){if(!n)return ut;let t,e;return typeof n=="string"?(e="",n.charAt(0)!=="^"&&(e+="^"),e+=n,n.charAt(n.length-1)!=="$"&&(e+="$"),t=new RegExp(e)):(e=n.toString(),t=n),i=>{if(Ot(i.value))return null;let o=i.value;return t.test(o)?null:{pattern:{requiredPattern:e,actualValue:o}}}}function ut(n){return null}function Zn(n){return n!=null}function Qn(n){return ln(n)?tn(n):n}function Kn(n){let t={};return n.forEach(e=>{t=e!=null?U(U({},t),e):t}),Object.keys(t).length===0?null:t}function Jn(n,t){return t.map(e=>e(n))}function ao(n){return!n.validate}function ei(n){return n.map(t=>ao(t)?t:e=>t.validate(e))}function ti(n){if(!n)return null;let t=n.filter(Zn);return t.length==0?null:function(e){return Kn(Jn(e,t))}}function ni(n){return n!=null?ti(ei(n)):null}function ii(n){if(!n)return null;let t=n.filter(Zn);return t.length==0?null:function(e){let i=Jn(e,t).map(Qn);return on(i).pipe(nn(Kn))}}function oi(n){return n!=null?ii(ei(n)):null}function Rn(n,t){return n===null?[t]:Array.isArray(n)?[...n,t]:[n,t]}function ri(n){return n._rawValidators}function ai(n){return n._rawAsyncValidators}function Ft(n){return n?Array.isArray(n)?n:[n]:[]}function ct(n,t){return Array.isArray(n)?n.includes(t):n===t}function jn(n,t){let e=Ft(t);return Ft(n).forEach(o=>{ct(e,o)||e.push(o)}),e}function $n(n,t){return Ft(t).filter(e=>!ct(n,e))}var pt=class{get value(){return this.control?this.control.value:null}get valid(){return this.control?this.control.valid:null}get invalid(){return this.control?this.control.invalid:null}get pending(){return this.control?this.control.pending:null}get disabled(){return this.control?this.control.disabled:null}get enabled(){return this.control?this.control.enabled:null}get errors(){return this.control?this.control.errors:null}get pristine(){return this.control?this.control.pristine:null}get dirty(){return this.control?this.control.dirty:null}get touched(){return this.control?this.control.touched:null}get status(){return this.control?this.control.status:null}get untouched(){return this.control?this.control.untouched:null}get statusChanges(){return this.control?this.control.statusChanges:null}get valueChanges(){return this.control?this.control.valueChanges:null}get path(){return null}_composedValidatorFn;_composedAsyncValidatorFn;_rawValidators=[];_rawAsyncValidators=[];_setValidators(t){this._rawValidators=t||[],this._composedValidatorFn=ni(this._rawValidators)}_setAsyncValidators(t){this._rawAsyncValidators=t||[],this._composedAsyncValidatorFn=oi(this._rawAsyncValidators)}get validator(){return this._composedValidatorFn||null}get asyncValidator(){return this._composedAsyncValidatorFn||null}_onDestroyCallbacks=[];_registerOnDestroy(t){this._onDestroyCallbacks.push(t)}_invokeOnDestroyCallbacks(){this._onDestroyCallbacks.forEach(t=>t()),this._onDestroyCallbacks=[]}reset(t=void 0){this.control?.reset(t)}hasError(t,e){return this.control?this.control.hasError(t,e):!1}getError(t,e){return this.control?this.control.getError(t,e):null}},Me=class extends pt{name;get formDirective(){return null}get path(){return null}};var je="VALID",lt="INVALID",De="PENDING",$e="DISABLED",ce=class{},gt=class extends ce{value;source;constructor(t,e){super(),this.value=t,this.source=e}},Le=class extends ce{pristine;source;constructor(t,e){super(),this.pristine=t,this.source=e}},Ge=class extends ce{touched;source;constructor(t,e){super(),this.touched=t,this.source=e}},Ie=class extends ce{status;source;constructor(t,e){super(),this.status=t,this.source=e}},kt=class extends ce{source;constructor(t){super(),this.source=t}},me=class extends ce{source;constructor(t){super(),this.source=t}};function jt(n){return(_t(n)?n.validators:n)||null}function so(n){return Array.isArray(n)?ni(n):n||null}function $t(n,t){return(_t(t)?t.asyncValidators:n)||null}function lo(n){return Array.isArray(n)?oi(n):n||null}function _t(n){return n!=null&&!Array.isArray(n)&&typeof n=="object"}function si(n,t,e){let i=n.controls;if(!(t?Object.keys(i):i).length)throw new ve(1e3,"");if(!di(i,e))throw new ve(1001,"")}function li(n,t,e){n._forEachChild((i,o)=>{if(e[o]===void 0)throw new ve(-1002,"")})}var uo=Symbol();var Se=class{_pendingDirty=!1;_hasOwnPendingAsyncValidator=null;_pendingTouched=!1;_onCollectionChange=()=>{};_updateOn;_hasRequired=B(!1);_parent=null;_asyncValidationSubscription;_composedValidatorFn;_composedAsyncValidatorFn;_rawValidators;_rawAsyncValidators;value;constructor(t,e){this[uo]=!0,this._assignValidators(t),this._assignAsyncValidators(e)}get validator(){return this._composedValidatorFn}set validator(t){this._rawValidators=this._composedValidatorFn=t,this._updateHasRequiredValidator()}get asyncValidator(){return this._composedAsyncValidatorFn}set asyncValidator(t){this._rawAsyncValidators=this._composedAsyncValidatorFn=t}get parent(){return this._parent}get status(){return R(this.statusReactive)}set status(t){R(()=>this.statusReactive.set(t))}_status=y(()=>this.statusReactive());statusReactive=B(void 0);get valid(){return this.status===je}get invalid(){return this.status===lt}get pending(){return this.status===De}get disabled(){return this.status===$e}get enabled(){return this.status!==$e}get errors(){return R(this.errorsReactive)}set errors(t){R(()=>this.errorsReactive.set(t))}_errors=y(()=>this.errorsReactive());errorsReactive=B(null);get pristine(){return R(this.pristineReactive)}set pristine(t){R(()=>this.pristineReactive.set(t))}_pristine=y(()=>this.pristineReactive());pristineReactive=B(!0);get dirty(){return!this.pristine}get touched(){return R(this.touchedReactive)}set touched(t){R(()=>this.touchedReactive.set(t))}_touched=y(()=>this.touchedReactive());touchedReactive=B(!1);get untouched(){return!this.touched}_events=new en;events=this._events.asObservable();valueChanges;statusChanges;get updateOn(){return this._updateOn?this._updateOn:this.parent?this.parent.updateOn:"change"}setValidators(t){this._assignValidators(t)}setAsyncValidators(t){this._assignAsyncValidators(t)}addValidators(t){this.setValidators(jn(t,this._rawValidators))}addAsyncValidators(t){this.setAsyncValidators(jn(t,this._rawAsyncValidators))}removeValidators(t){this.setValidators($n(t,this._rawValidators))}removeAsyncValidators(t){this.setAsyncValidators($n(t,this._rawAsyncValidators))}hasValidator(t){return ct(this._rawValidators,t)}hasAsyncValidator(t){return ct(this._rawAsyncValidators,t)}clearValidators(){this.validator=null}clearAsyncValidators(){this.asyncValidator=null}markAsTouched(t={}){let e=this.touched===!1;this.touched=!0;let i=t.sourceControl??this;t.onlySelf||this._parent?.markAsTouched(z(U({},t),{sourceControl:i})),e&&t.emitEvent!==!1&&this._events.next(new Ge(!0,i))}markAllAsDirty(t={}){this.markAsDirty({onlySelf:!0,emitEvent:t.emitEvent,sourceControl:this}),this._forEachChild(e=>e.markAllAsDirty(t))}markAllAsTouched(t={}){this.markAsTouched({onlySelf:!0,emitEvent:t.emitEvent,sourceControl:this}),this._forEachChild(e=>e.markAllAsTouched(t))}markAsUntouched(t={}){let e=this.touched===!0;this.touched=!1,this._pendingTouched=!1;let i=t.sourceControl??this;this._forEachChild(o=>{o.markAsUntouched({onlySelf:!0,emitEvent:t.emitEvent,sourceControl:i})}),t.onlySelf||this._parent?._updateTouched(t,i),e&&t.emitEvent!==!1&&this._events.next(new Ge(!1,i))}markAsDirty(t={}){let e=this.pristine===!0;this.pristine=!1;let i=t.sourceControl??this;t.onlySelf||this._parent?.markAsDirty(z(U({},t),{sourceControl:i})),e&&t.emitEvent!==!1&&this._events.next(new Le(!1,i))}markAsPristine(t={}){let e=this.pristine===!1;this.pristine=!0,this._pendingDirty=!1;let i=t.sourceControl??this;this._forEachChild(o=>{o.markAsPristine({onlySelf:!0,emitEvent:t.emitEvent})}),t.onlySelf||this._parent?._updatePristine(t,i),e&&t.emitEvent!==!1&&this._events.next(new Le(!0,i))}markAsPending(t={}){this.status=De;let e=t.sourceControl??this;t.emitEvent!==!1&&(this._events.next(new Ie(this.status,e)),this.statusChanges.emit(this.status)),t.onlySelf||this._parent?.markAsPending(z(U({},t),{sourceControl:e}))}disable(t={}){let e=this._parentMarkedDirty(t.onlySelf);this.status=$e,this.errors=null,this._forEachChild(o=>{o.disable(z(U({},t),{onlySelf:!0}))}),this._updateValue();let i=t.sourceControl??this;t.emitEvent!==!1&&(this._events.next(new gt(this.value,i)),this._events.next(new Ie(this.status,i)),this.valueChanges.emit(this.value),this.statusChanges.emit(this.status)),this._updateAncestors(z(U({},t),{skipPristineCheck:e}),this),this._onDisabledChange.forEach(o=>o(!0))}enable(t={}){let e=this._parentMarkedDirty(t.onlySelf);this.status=je,this._forEachChild(i=>{i.enable(z(U({},t),{onlySelf:!0}))}),this.updateValueAndValidity({onlySelf:!0,emitEvent:t.emitEvent}),this._updateAncestors(z(U({},t),{skipPristineCheck:e}),this),this._onDisabledChange.forEach(i=>i(!1))}_updateAncestors(t,e){t.onlySelf||(this._parent?.updateValueAndValidity(t),t.skipPristineCheck||this._parent?._updatePristine({},e),this._parent?._updateTouched({},e))}setParent(t){this._parent=t}getRawValue(){return this.value}updateValueAndValidity(t={}){if(this._setInitialStatus(),this._updateValue(),this.enabled){let i=this._cancelExistingSubscription();this.errors=this._runValidator(),this.status=this._calculateStatus(),(this.status===je||this.status===De)&&this._runAsyncValidator(i,t.emitEvent)}let e=t.sourceControl??this;t.emitEvent!==!1&&(this._events.next(new gt(this.value,e)),this._events.next(new Ie(this.status,e)),this.valueChanges.emit(this.value),this.statusChanges.emit(this.status)),t.onlySelf||this._parent?.updateValueAndValidity(z(U({},t),{sourceControl:e}))}_updateTreeValidity(t={emitEvent:!0}){this._forEachChild(e=>e._updateTreeValidity(t)),this.updateValueAndValidity({onlySelf:!0,emitEvent:t.emitEvent})}_setInitialStatus(){this.status=this._allControlsDisabled()?$e:je}_runValidator(){return this.validator?this.validator(this):null}_runAsyncValidator(t,e){if(this.asyncValidator){this.status=De,this._hasOwnPendingAsyncValidator={emitEvent:e!==!1,shouldHaveEmitted:t!==!1};let i=Qn(this.asyncValidator(this));this._asyncValidationSubscription=i.subscribe(o=>{this._hasOwnPendingAsyncValidator=null,this.setErrors(o,{emitEvent:e,shouldHaveEmitted:t})})}}_cancelExistingSubscription(){if(this._asyncValidationSubscription){this._asyncValidationSubscription.unsubscribe();let t=(this._hasOwnPendingAsyncValidator?.emitEvent||this._hasOwnPendingAsyncValidator?.shouldHaveEmitted)??!1;return this._hasOwnPendingAsyncValidator=null,t}return!1}setErrors(t,e={}){this.errors=t,this._updateControlsErrors(e.emitEvent!==!1,this,e.shouldHaveEmitted)}get(t){let e=t;return e==null||(Array.isArray(e)||(e=e.split(".")),e.length===0)?null:e.reduce((i,o)=>i&&i._find(o),this)}getError(t,e){let i=e?this.get(e):this;return i?.errors?i.errors[t]:null}hasError(t,e){return!!this.getError(t,e)}get root(){let t=this;for(;t._parent;)t=t._parent;return t}_updateControlsErrors(t,e,i){this.status=this._calculateStatus(),t&&this.statusChanges.emit(this.status),(t||i)&&this._events.next(new Ie(this.status,e)),this._parent&&this._parent._updateControlsErrors(t,e,i)}_initObservables(){this.valueChanges=new we,this.statusChanges=new we}_calculateStatus(){return this._allControlsDisabled()?$e:this.errors?lt:this._hasOwnPendingAsyncValidator||this._anyControlsHaveStatus(De)?De:this._anyControlsHaveStatus(lt)?lt:je}_anyControlsHaveStatus(t){return this._anyControls(e=>e.status===t)}_anyControlsDirty(){return this._anyControls(t=>t.dirty)}_anyControlsTouched(){return this._anyControls(t=>t.touched)}_updatePristine(t,e){let i=!this._anyControlsDirty(),o=this.pristine!==i;this.pristine=i,t.onlySelf||this._parent?._updatePristine(t,e),o&&this._events.next(new Le(this.pristine,e))}_updateTouched(t={},e){this.touched=this._anyControlsTouched(),this._events.next(new Ge(this.touched,e)),t.onlySelf||this._parent?._updateTouched(t,e)}_onDisabledChange=[];_registerOnCollectionChange(t){this._onCollectionChange=t}_setUpdateStrategy(t){_t(t)&&t.updateOn!=null&&(this._updateOn=t.updateOn)}_parentMarkedDirty(t){return!t&&!!this._parent?.dirty&&!this._parent._anyControlsDirty()}_find(t){return null}_assignValidators(t){this._rawValidators=Array.isArray(t)?t.slice():t,this._composedValidatorFn=so(this._rawValidators),this._updateHasRequiredValidator()}_assignAsyncValidators(t){this._rawAsyncValidators=Array.isArray(t)?t.slice():t,this._composedAsyncValidatorFn=lo(this._rawAsyncValidators)}_updateHasRequiredValidator(){R(()=>this._hasRequired.set(this.hasValidator(P.required)))}};function di(n,t){return Object.hasOwn(n,t)}function co(n){return n.tagName==="INPUT"||n.tagName==="SELECT"||n.tagName==="TEXTAREA"}function po(n,t,e,i){switch(e){case"name":n.setAttribute(t,e,i);break;case"disabled":case"readonly":case"required":i?n.setAttribute(t,e,""):n.removeAttribute(t,e);break;case"max":case"min":case"minLength":case"maxLength":i!==void 0?n.setAttribute(t,e,i.toString()):n.removeAttribute(t,e);break}}var wt=class{kind;context;control;message;constructor({kind:t,context:e,control:i}){this.kind=t,this.context=e,this.control=i}},go=new L(""),ui=new L("",{factory:()=>Lt}),Lt="always";function ho(n,t){return[...t.path,n]}function fo(n,t,e=Lt){Ct(n,t),t.valueAccessor.writeValue(n.value),(n.disabled||e==="always")&&t.valueAccessor.setDisabledState?.(n.disabled),bo(n,t),vo(n,t),yo(n,t),mo(n,t)}function Ln(n,t,e=!0){let i=()=>{};t?.valueAccessor?.registerOnChange(i),t?.valueAccessor?.registerOnTouched(i),ft(n,t),n&&(t._invokeOnDestroyCallbacks(),n._registerOnCollectionChange(()=>{}))}function ht(n,t){n.forEach(e=>{e.registerOnValidatorChange&&e.registerOnValidatorChange(t)})}function mo(n,t){if(t.valueAccessor.setDisabledState){let e=i=>{t.valueAccessor.setDisabledState(i)};n.registerOnDisabledChange(e),t._registerOnDestroy(()=>{n._unregisterOnDisabledChange(e)})}}function Ct(n,t){let e=ri(n);t.validator!==null?n.setValidators(Rn(e,t.validator)):typeof e=="function"&&n.setValidators([e]);let i=ai(n);t.asyncValidator!==null?n.setAsyncValidators(Rn(i,t.asyncValidator)):typeof i=="function"&&n.setAsyncValidators([i]);let o=()=>n.updateValueAndValidity();ht(t._rawValidators,o),ht(t._rawAsyncValidators,o)}function ft(n,t){let e=!1;if(n!==null){if(t.validator!==null){let o=ri(n);if(Array.isArray(o)&&o.length>0){let r=o.filter(g=>g!==t.validator);r.length!==o.length&&(e=!0,n.setValidators(r))}}if(t.asyncValidator!==null){let o=ai(n);if(Array.isArray(o)&&o.length>0){let r=o.filter(g=>g!==t.asyncValidator);r.length!==o.length&&(e=!0,n.setAsyncValidators(r))}}}let i=()=>{};return ht(t._rawValidators,i),ht(t._rawAsyncValidators,i),e}function bo(n,t){t.valueAccessor.registerOnChange(e=>{n._pendingValue=e,n._pendingChange=!0,n._pendingDirty=!0,n.updateOn==="change"&&ci(n,t)})}function yo(n,t){t.valueAccessor.registerOnTouched(()=>{n._pendingTouched=!0,n.updateOn==="blur"&&n._pendingChange&&ci(n,t),n.updateOn!=="submit"&&n.markAsTouched()})}function ci(n,t){n._pendingDirty&&n.markAsDirty(),n.setValue(n._pendingValue,{emitModelToViewChange:!1}),t.viewToModelUpdate(n._pendingValue),n._pendingChange=!1}function vo(n,t){let e=(i,o)=>{t.valueAccessor.writeValue(i),o&&t.viewToModelUpdate(i)};n.registerOnChange(e),t._registerOnDestroy(()=>{n._unregisterOnChange(e)})}function _o(n,t){n==null,Ct(n,t)}function Co(n,t){return ft(n,t)}function xo(n,t){if(!Object.hasOwn(n,"model"))return!1;let e=n.model;return e.isFirstChange()?!0:!Object.is(t,e.currentValue)}function Do(n){return Object.getPrototypeOf(n.constructor)===yt}function Io(n,t){n._syncPendingControls(),t.forEach(e=>{let i=e.control;i.updateOn==="submit"&&i._pendingChange&&(e.viewToModelUpdate(i._pendingValue),i._pendingChange=!1)})}function Mo(n,t){if(!t)return null;Array.isArray(t);let e,i,o;return t.forEach(r=>{r.constructor===vt?e=r:Do(r)?i=r:o=r}),o||i||e||null}function So(n,t){let e=n.indexOf(t);e>-1&&n.splice(e,1)}var No=(()=>{class n{_validator=ut;_onChange;get _enabled(){return this.enabledReactive()}enabledReactive=B(void 0);ngOnChanges(e){if(this.inputName in e){let i=this.normalizeInput(e[this.inputName].currentValue),o=this.enabled(i);this.enabledReactive.set(o),this._validator=o?this.createValidator(i):ut,this._onChange?.()}}validate(e){return this._validator(e)}registerOnValidatorChange(e){this._onChange=e}enabled(e){return e!=null}static \u0275fac=function(i){return new(i||n)};static \u0275dir=I({type:n,features:[Qe]})}return n})();var Vo={provide:Rt,useExisting:re(()=>pi),multi:!0};var pi=(()=>{class n extends No{required;inputName="required";normalizeInput=F;createValidator=e=>Yn;enabled(e){return e}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(n)))(o||n)}})();static \u0275dir=I({type:n,selectors:[["","required","","formControlName","",3,"type","checkbox"],["","required","","formControl","",3,"type","checkbox"],["","required","","ngModel","",3,"type","checkbox"]],hostVars:1,hostBindings:function(i,o){i&2&&V("required",o._enabled?"":null)},inputs:{required:"required"},standalone:!1,features:[O([Vo]),D]})}return n})();var Ao={provide:go,useFactory:()=>{let n=_(pe,{self:!0});return{setParseErrors:t=>{n.setParseErrorSource(t)},set onReset(t){n.onReset=t}}}},pe=class extends pt{_parent=null;name=null;valueAccessor=null;isCustomControlBased=!1;userOnReset;resetSubscription;set onReset(t){this.userOnReset=t,this.resetSubscription?.unsubscribe(),this.resetSubscription=void 0,this.control&&(this.resetSubscription=this.control.events.subscribe(e=>{e instanceof me&&this.control&&this.userOnReset?.(this.control.value)}),this.subscription?.add(this.resetSubscription))}isNativeFormElement=!1;rawValueAccessors;_selectedValueAccessor=null;get selectedValueAccessor(){return this._selectedValueAccessor??=Mo(this,this.rawValueAccessors)}parseErrorsValidator=null;renderer;injector;requiredValidatorViaDi;subscription;customControlBindings=null;pendingCustomValue=void 0;hasPendingCustomValue=!1;constructor(t,e,i){super(),this.injector=t,this.renderer=e,this.rawValueAccessors=i,this.injector?.get(ke)?.onDestroy(()=>{this.removeParseErrorsValidator(this.control),this.subscription?.unsubscribe()})}setupCustomControl(){this.subscription?.unsubscribe();let t=this.control,e=this.injector?.get(ot);if(!t||!e)return;Ct(t,this);let i=e.markForCheck.bind(e);if(this.subscription=new Jt,this.subscription.add(()=>this.discardPendingCustomValue(t)),typeof t.registerOnChange=="function"){let o=(r,g)=>{this.discardPendingCustomValue(t),g&&this.viewToModelUpdate(r),i()};t.registerOnChange(o),this.subscription.add(()=>t._unregisterOnChange(o))}this.subscription.add(t.valueChanges.subscribe(i)),this.subscription.add(t.statusChanges.subscribe(i)),this.resetSubscription?.unsubscribe(),this.resetSubscription=void 0,this.userOnReset&&(this.resetSubscription=t.events.subscribe(o=>{o instanceof me&&this.control&&this.userOnReset?.(this.control.value)}),this.subscription.add(this.resetSubscription)),this.parseErrorsValidator&&t.addValidators(this.parseErrorsValidator)}ngControlCreate(t){!t.nativeElement.hasAttribute?.("ngNoCva")&&(this.rawValueAccessors&&this.rawValueAccessors.length>0||this.valueAccessor!==null)||!t.customControl||(this.isCustomControlBased=!0,t.listenToCustomControlModel(o=>{let r=this.control;r&&(r._pendingValue=o,r._pendingChange=!0,r._pendingDirty=!0,this.pendingCustomValue=o,this.hasPendingCustomValue=!0,r.updateOn==="change"&&this.updateControlFromCustom(r))}),t.listenToCustomControlOutput("touch",()=>{let o=this.control;o&&(o._pendingTouched=!0,o.updateOn==="blur"&&o._pendingChange&&this.updateControlFromCustom(o),o.updateOn!=="submit"&&o.markAsTouched())}),this.customControlBindings={},this.isNativeFormElement=co(t.nativeElement),this.requiredValidatorViaDi=this._rawValidators.find(o=>o instanceof pi))}updateControlFromCustom(t){let e=t._pendingValue;t._pendingChange=!1,this.clearPendingCustomValue(),this.customControlBindings&&(this.customControlBindings.value=e),t._pendingDirty&&t.markAsDirty(),t.setValue(e,{emitModelToViewChange:!1}),this.viewToModelUpdate(t.value)}discardPendingCustomValue(t){this.hasPendingCustomValue&&(this.customControlBindings&&(this.customControlBindings.value=this.pendingCustomValue),this.clearPendingCustomValue(),t._pendingValue=t.value,t._pendingChange=!1,t._pendingDirty=!1)}clearPendingCustomValue(){this.pendingCustomValue=void 0,this.hasPendingCustomValue=!1}ngControlUpdate(t){if(!this.isCustomControlBased)return;let e=this.control,i=this.customControlBindings;if(!e||!i)return;this.hasPendingCustomValue&&!e._pendingChange&&(i.value=this.pendingCustomValue,this.clearPendingCustomValue()),e._status(),e._errors(),Object.is(i.value,e.value)||(this.discardPendingCustomValue(e),i.value=e.value,t.setCustomControlModelInput(e.value)),this.bindControlProperty(t,i,"touched",e.touched),this.bindControlProperty(t,i,"dirty",e.dirty),this.bindControlProperty(t,i,"valid",e.valid),this.bindControlProperty(t,i,"invalid",e.invalid),this.bindControlProperty(t,i,"pending",e.pending),this.bindControlProperty(t,i,"disabled",e.disabled);let o=this.requiredValidatorViaDi;if(o){let g=this.isRequired;t.setInputOnDirectives("required",g,(x,$)=>$!==o&&x!==g)}else this.bindControlProperty(t,i,"required",this.isRequired);let r=e.errors;if(i.errors!==r){i.errors=r;let g=this._convertErrors(r);t.setInputOnDirectives("errors",g)}}get isRequired(){return(this.requiredValidatorViaDi?._enabled||this.control?._hasRequired())??!1}bindControlProperty(t,e,i,o){if(e[i]===o)return;e[i]=o;let r=t.setInputOnDirectives(i,o);this.isNativeFormElement&&!r&&(i==="disabled"||i==="required")&&this.renderer&&po(this.renderer,t.nativeElement,i,o)}_convertErrors(t){if(t===null)return[];let e=this.control;return Object.entries(t).map(([i,o])=>new wt({context:o,kind:i,control:e}))}setParseErrorSource(t){if(t===void 0)return;let e=null,i=y(()=>{let o=t();return o.length===0?null:o.reduce((r,g)=>(r[g.kind]=g,r),{})});this.parseErrorsValidator=()=>(e=R(i),e),se(()=>{let o=i();o!==e&&(e=o,this.control?.updateValueAndValidity({emitEvent:!1}),this.injector?.get(ot)?.markForCheck())},{injector:this.injector})}removeParseErrorsValidator(t){this.parseErrorsValidator&&(t?.removeValidators(this.parseErrorsValidator),t?.updateValueAndValidity({emitEvent:!1}))}},mt=class{_cd;constructor(t){this._cd=t}get isTouched(){return this._cd?.control?._touched?.(),!!this._cd?.control?.touched}get isUntouched(){return!!this._cd?.control?.untouched}get isPristine(){return this._cd?.control?._pristine?.(),!!this._cd?.control?.pristine}get isDirty(){return!!this._cd?.control?.dirty}get isValid(){return this._cd?.control?._status?.(),!!this._cd?.control?.valid}get isInvalid(){return!!this._cd?.control?.invalid}get isPending(){return!!this._cd?.control?.pending}get isSubmitted(){return this._cd?._submitted?.(),!!this._cd?.submitted}};var gi=(()=>{class n extends mt{constructor(e){super(e)}static \u0275fac=function(i){return new(i||n)(S(pe,2))};static \u0275dir=I({type:n,selectors:[["","formControlName",""],["","ngModel",""],["","formControl",""]],hostVars:14,hostBindings:function(i,o){i&2&&fe("ng-untouched",o.isUntouched)("ng-touched",o.isTouched)("ng-pristine",o.isPristine)("ng-dirty",o.isDirty)("ng-valid",o.isValid)("ng-invalid",o.isInvalid)("ng-pending",o.isPending)},standalone:!1,features:[D]})}return n})(),hi=(()=>{class n extends mt{constructor(e){super(e)}static \u0275fac=function(i){return new(i||n)(S(Me,10))};static \u0275dir=I({type:n,selectors:[["","formGroupName",""],["","formArrayName",""],["","ngModelGroup",""],["","formGroup",""],["","formArray",""],["form",3,"ngNoForm",""],["","ngForm",""]],hostVars:16,hostBindings:function(i,o){i&2&&fe("ng-untouched",o.isUntouched)("ng-touched",o.isTouched)("ng-pristine",o.isPristine)("ng-dirty",o.isDirty)("ng-valid",o.isValid)("ng-invalid",o.isInvalid)("ng-pending",o.isPending)("ng-submitted",o.isSubmitted)},standalone:!1,features:[D]})}return n})(),bt=class extends Se{constructor(t,e,i){super(jt(e),$t(i,e)),this.controls=t,this._initObservables(),this._setUpdateStrategy(e),this._setUpControls(),this.updateValueAndValidity({onlySelf:!0,emitEvent:!!this.asyncValidator})}controls;registerControl(t,e){let i=this._find(t);return i||(this.controls[t]=e,e.setParent(this),e._registerOnCollectionChange(this._onCollectionChange),e)}addControl(t,e,i={}){this.registerControl(t,e),this.updateValueAndValidity({emitEvent:i.emitEvent}),this._onCollectionChange()}removeControl(t,e={}){let i=this._find(t);i&&i._registerOnCollectionChange(()=>{}),delete this.controls[t],this.updateValueAndValidity({emitEvent:e.emitEvent}),this._onCollectionChange()}setControl(t,e,i={}){let o=this._find(t);o&&o._registerOnCollectionChange(()=>{}),delete this.controls[t],e&&this.registerControl(t,e),this.updateValueAndValidity({emitEvent:i.emitEvent}),this._onCollectionChange()}contains(t){return this._find(t)?.enabled===!0}setValue(t,e={}){R(()=>{li(this,!0,t),Object.keys(t).forEach(i=>{si(this,!0,i),this.controls[i].setValue(t[i],{onlySelf:!0,emitEvent:e.emitEvent})}),this.updateValueAndValidity(e)})}patchValue(t,e={}){t!=null&&(Object.keys(t).forEach(i=>{let o=this._find(i);o&&o.patchValue(t[i],{onlySelf:!0,emitEvent:e.emitEvent})}),this.updateValueAndValidity(e))}reset(t={},e={}){this._forEachChild((i,o)=>{i.reset(t?t[o]:null,z(U({},e),{onlySelf:!0}))}),this._updatePristine(e,this),this._updateTouched(e,this),this.updateValueAndValidity(e),e?.emitEvent!==!1&&this._events.next(new me(this))}getRawValue(){return this._reduceChildren({},(t,e,i)=>(t[i]=e.getRawValue(),t))}_syncPendingControls(){let t=this._reduceChildren(!1,(e,i)=>i._syncPendingControls()?!0:e);return t&&this.updateValueAndValidity({onlySelf:!0}),t}_forEachChild(t){Object.keys(this.controls).forEach(e=>{let i=this.controls[e];i&&t(i,e)})}_setUpControls(){this._forEachChild(t=>{t.setParent(this),t._registerOnCollectionChange(this._onCollectionChange)})}_updateValue(){this.value=this._reduceValue()}_anyControls(t){for(let[e,i]of Object.entries(this.controls))if(this.contains(e)&&t(i))return!0;return!1}_reduceValue(){let t={};return this._reduceChildren(t,(e,i,o)=>((i.enabled||this.disabled)&&(e[o]=i.value),e))}_reduceChildren(t,e){let i=t;return this._forEachChild((o,r)=>{i=e(i,o,r)}),i}_allControlsDisabled(){for(let t of Object.keys(this.controls))if(this.controls[t].enabled)return!1;return Object.keys(this.controls).length>0||this.disabled}_find(t){return di(this.controls,t)?this.controls[t]:null}};var Tt=class extends bt{};function Gn(n,t){let e=n.indexOf(t);e>-1&&n.splice(e,1)}function Un(n){return typeof n=="object"&&n!==null&&Object.keys(n).length===2&&"value"in n&&"disabled"in n}var dt=class extends Se{defaultValue=null;_onChange=[];_pendingValue;_pendingChange=!1;constructor(t=null,e,i){super(jt(e),$t(i,e)),this._applyFormState(t),this._setUpdateStrategy(e),this._initObservables(),this.updateValueAndValidity({onlySelf:!0,emitEvent:!!this.asyncValidator}),_t(e)&&(e.nonNullable||e.initialValueIsDefault)&&(Un(t)?this.defaultValue=t.value:this.defaultValue=t)}setValue(t,e={}){R(()=>{this.value=this._pendingValue=t,this._onChange.length&&e.emitModelToViewChange!==!1&&this._onChange.forEach(i=>i(this.value,e.emitViewToModelChange!==!1)),this.updateValueAndValidity(e)})}patchValue(t,e={}){this.setValue(t,e)}reset(t=this.defaultValue,e={}){this._applyFormState(t),this.markAsPristine(e),this.markAsUntouched(e),this.setValue(this.value,e),e.overwriteDefaultValue&&(this.defaultValue=this.value),this._pendingChange=!1,e?.emitEvent!==!1&&this._events.next(new me(this))}_updateValue(){}_anyControls(t){return!1}_allControlsDisabled(){return this.disabled}registerOnChange(t){this._onChange.push(t)}_unregisterOnChange(t){Gn(this._onChange,t)}registerOnDisabledChange(t){this._onDisabledChange.push(t)}_unregisterOnDisabledChange(t){Gn(this._onDisabledChange,t)}_forEachChild(t){}_syncPendingControls(){return this.updateOn==="submit"&&(this._pendingDirty&&this.markAsDirty(),this._pendingTouched&&this.markAsTouched(),this._pendingChange)?(this.setValue(this._pendingValue,{onlySelf:!0,emitModelToViewChange:!1}),!0):!1}_applyFormState(t){Un(t)?(this.value=this._pendingValue=t.value,t.disabled?this.disable({onlySelf:!0,emitEvent:!1}):this.enable({onlySelf:!0,emitEvent:!1})):this.value=this._pendingValue=t}};var Eo=n=>n instanceof dt;var Fo=(()=>{class n extends Me{callSetDisabledState;get submitted(){return R(this._submittedReactive)}set submitted(e){this._submittedReactive.set(e)}_submitted=y(()=>this._submittedReactive());_submittedReactive=B(!1);_oldForm;_onCollectionChange=()=>this._updateDomValue();directives=[];constructor(e,i,o){super(),this.callSetDisabledState=o,this._setValidators(e),this._setAsyncValidators(i)}ngOnChanges(e){this.onChanges(e)}ngOnDestroy(){this.onDestroy()}onChanges(e){if(!this.form)throw new ve(1052,!1);Object.hasOwn(e,"form")&&(this._updateValidators(),this._updateDomValue(),this._updateRegistrations(),this._oldForm=this.form)}onDestroy(){this.form&&(ft(this.form,this),this.form._onCollectionChange===this._onCollectionChange&&this.form._registerOnCollectionChange(()=>{}))}get formDirective(){return this}get path(){return[]}addControl(e){let i=this.form.get(e.path);if(!i)throw new ve(-1055,!1);return e._setupWithForm(i,this.callSetDisabledState),i.updateValueAndValidity({emitEvent:!1}),this.directives.push(e),i}getControl(e){return this.form.get(e.path)}removeControl(e){Ln(e.control||null,e,!1),So(this.directives,e)}addFormGroup(e){this._setUpFormContainer(e)}removeFormGroup(e){this._cleanUpFormContainer(e)}getFormGroup(e){return this.form.get(e.path)}getFormArray(e){return this.form.get(e.path)}addFormArray(e){this._setUpFormContainer(e)}removeFormArray(e){this._cleanUpFormContainer(e)}updateModel(e,i){this.form.get(e.path).setValue(i)}onReset(){this.resetForm()}resetForm(e=void 0,i={}){this.form.reset(e,i),this._submittedReactive.set(!1)}onSubmit(e){return this.submitted=!0,Io(this.form,this.directives),this.ngSubmit.emit(e),this.form._events.next(new kt(this.control)),e?.target?.method==="dialog"}_updateDomValue(){this.directives.forEach(e=>{let i=e.control,o=this.form.get(e.path);i!==o&&(Ln(i||null,e),Eo(o)&&e._setupWithForm(o,this.callSetDisabledState))}),this.form._updateTreeValidity({emitEvent:!1})}_setUpFormContainer(e){let i=this.form.get(e.path);_o(i,e),i.updateValueAndValidity({emitEvent:!1})}_cleanUpFormContainer(e){let i=this.form?.get(e.path);i&&Co(i,e)&&i.updateValueAndValidity({emitEvent:!1})}_updateRegistrations(){this.form._registerOnCollectionChange(this._onCollectionChange),this._oldForm?._registerOnCollectionChange(()=>{})}_updateValidators(){Ct(this.form,this),this._oldForm&&ft(this._oldForm,this)}static \u0275fac=function(i){return new(i||n)(S(Rt,10),S(Xn,10),S(ui,8))};static \u0275dir=I({type:n,features:[D,Qe]})}return n})(),ko={provide:Me,useExisting:re(()=>Gt)},Gt=(()=>{class n extends Fo{form=null;ngSubmit=new we;get control(){return this.form}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(n)))(o||n)}})();static \u0275dir=I({type:n,selectors:[["","formGroup",""]],hostBindings:function(i,o){i&1&&k("submit",function(g){return o.onSubmit(g)})("reset",function(){return o.onReset()})},inputs:{form:[0,"formGroup","form"]},outputs:{ngSubmit:"ngSubmit"},exportAs:["ngForm"],standalone:!1,features:[O([ko]),D]})}return n})();var fi=(()=>{class n{static \u0275fac=function(i){return new(i||n)};static \u0275dir=I({type:n,selectors:[["form",3,"ngNoForm","",3,"ngNativeValidate",""]],hostAttrs:["novalidate",""],standalone:!1})}return n})(),wo={provide:Ue,useExisting:re(()=>Ut),multi:!0},Ut=(()=>{class n extends yt{writeValue(e){let i=e??"";this.setProperty("value",i)}registerOnChange(e){this.onChange=i=>{e(i==""?null:parseFloat(i))}}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(n)))(o||n)}})();static \u0275dir=I({type:n,selectors:[["input","type","number","formControlName","",3,"ngNoCva",""],["input","type","number","formControl","",3,"ngNoCva",""],["input","type","number","ngModel","",3,"ngNoCva",""]],hostBindings:function(i,o){i&1&&k("input",function(g){return o.onChange(g.target.value)})("blur",function(){return o.onTouched()})},standalone:!1,features:[O([wo]),D]})}return n})();var Bt=class extends Se{constructor(t,e,i){super(jt(e),$t(i,e)),this.controls=t,this._initObservables(),this._setUpdateStrategy(e),this._setUpControls(),this.updateValueAndValidity({onlySelf:!0,emitEvent:!!this.asyncValidator})}controls;at(t){return this.controls[this._adjustIndex(t)]}push(t,e={}){Array.isArray(t)?t.forEach(i=>{this.controls.push(i),this._registerControl(i)}):(this.controls.push(t),this._registerControl(t)),this.updateValueAndValidity({emitEvent:e.emitEvent}),this._onCollectionChange()}insert(t,e,i={}){this.controls.splice(t,0,e),this._registerControl(e),this.updateValueAndValidity({emitEvent:i.emitEvent})}removeAt(t,e={}){let i=this._adjustIndex(t);i<0&&(i=0),this.controls[i]&&this.controls[i]._registerOnCollectionChange(()=>{}),this.controls.splice(i,1),this.updateValueAndValidity({emitEvent:e.emitEvent})}setControl(t,e,i={}){let o=this._adjustIndex(t);o<0&&(o=0),this.controls[o]&&this.controls[o]._registerOnCollectionChange(()=>{}),this.controls.splice(o,1),e&&(this.controls.splice(o,0,e),this._registerControl(e)),this.updateValueAndValidity({emitEvent:i.emitEvent}),this._onCollectionChange()}get length(){return this.controls.length}setValue(t,e={}){R(()=>{li(this,!1,t),t.forEach((i,o)=>{si(this,!1,o),this.at(o).setValue(i,{onlySelf:!0,emitEvent:e.emitEvent})}),this.updateValueAndValidity(e)})}patchValue(t,e={}){t!=null&&(t.forEach((i,o)=>{this.at(o)&&this.at(o).patchValue(i,{onlySelf:!0,emitEvent:e.emitEvent})}),this.updateValueAndValidity(e))}reset(t=[],e={}){this._forEachChild((i,o)=>{i.reset(t[o],z(U({},e),{onlySelf:!0}))}),this._updatePristine(e,this),this._updateTouched(e,this),this.updateValueAndValidity(e),e?.emitEvent!==!1&&this._events.next(new me(this))}getRawValue(){return this.controls.map(t=>t.getRawValue())}clear(t={}){this.controls.length<1||(this._forEachChild(e=>e._registerOnCollectionChange(()=>{})),this.controls.splice(0),this.updateValueAndValidity({emitEvent:t.emitEvent}))}_adjustIndex(t){return t<0?t+this.length:t}_syncPendingControls(){let t=this.controls.reduce((e,i)=>i._syncPendingControls()?!0:e,!1);return t&&this.updateValueAndValidity({onlySelf:!0}),t}_forEachChild(t){this.controls.forEach((e,i)=>{t(e,i)})}_updateValue(){this.value=this.controls.filter(t=>t.enabled||this.disabled).map(t=>t.value)}_anyControls(t){return this.controls.some(e=>e.enabled&&t(e))}_setUpControls(){this._forEachChild(t=>this._registerControl(t))}_allControlsDisabled(){for(let t of this.controls)if(t.enabled)return!1;return this.controls.length>0||this.disabled}_registerControl(t){t.setParent(this),t._registerOnCollectionChange(this._onCollectionChange)}_find(t){return this.at(t)??null}};var mi=new L("");var To={provide:pe,useExisting:re(()=>qt)},qt=(()=>{class n extends pe{_ngModelWarningConfig;_added=!1;viewModel;control;name=null;set isDisabled(e){}model;update=new we;static _ngModelWarningSentOnce=!1;_ngModelWarningSent=!1;constructor(e,i,o,r,g,x,$){super($,x,r),this._ngModelWarningConfig=g,this._parent=e,this._setValidators(i),this._setAsyncValidators(o)}_setupWithForm(e,i){this.control=e,this.isCustomControlBased?this.setupCustomControl():(this.valueAccessor??=this.selectedValueAccessor,fo(e,this,i))}ngOnChanges(e){this._added||this._setUpControl(),xo(e,this.viewModel)&&(this.viewModel=this.model,this.formDirective.updateModel(this,this.model))}ngOnDestroy(){this.formDirective?.removeControl(this)}viewToModelUpdate(e){this.viewModel=e,this.update.emit(e)}get path(){return ho(this.name==null?this.name:this.name.toString(),this._parent)}get formDirective(){return this._parent?this._parent.formDirective:null}_setUpControl(){this.control=this.formDirective.addControl(this),this._added=!0}\u0275ngControlCreate(e){super.ngControlCreate(e)}\u0275ngControlUpdate(e){if(this.isCustomControlBased){if(!this.control){let i=this.formDirective?.getControl(this);if(!i)return;this.control=i}super.ngControlUpdate(e)}}static \u0275fac=function(i){return new(i||n)(S(Me,13),S(Rt,10),S(Xn,10),S(Ue,10),S(mi,8),S(_e,8),S(rn,8))};static \u0275dir=I({type:n,selectors:[["","formControlName",""]],inputs:{name:[0,"formControlName","name"],isDisabled:[0,"disabled","isDisabled"],model:[0,"ngModel","model"]},outputs:{update:"ngModelChange"},standalone:!1,features:[O([To,Ao]),D,Qe,dn(null)]})}return n})();var Bo={provide:Ue,useExisting:re(()=>xt),multi:!0};function bi(n,t){return n==null?`${t}`:(t&&typeof t=="object"&&(t="Object"),`${n}: ${t}`.slice(0,50))}function Oo(n){return n.split(":")[0]}var xt=(()=>{class n extends yt{value;_optionMap=new Map;_idCounter=0;set compareWith(e){this._compareWith=e}_compareWith=Object.is;appRefInjector=_(un).injector;destroyRef=_(ke);cdr=_(ot);_queuedWrite=!1;_writeValueAfterRender(){this._queuedWrite||this.appRefInjector.destroyed||(this._queuedWrite=!0,sn({write:()=>{this.destroyRef.destroyed||(this._queuedWrite=!1,this.writeValue(this.value))}},{injector:this.appRefInjector}))}writeValue(e){this.cdr.markForCheck(),this.value=e;let i=this._getOptionId(e),o=bi(i,e);this.setProperty("value",o)}registerOnChange(e){this.onChange=i=>{this.value=this._getOptionValue(i),e(this.value)}}_registerOption(){return(this._idCounter++).toString()}_getOptionId(e){for(let i of this._optionMap.keys())if(this._compareWith(this._optionMap.get(i),e))return i;return null}_getOptionValue(e){let i=Oo(e);return this._optionMap.has(i)?this._optionMap.get(i):e}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(n)))(o||n)}})();static \u0275dir=I({type:n,selectors:[["select","formControlName","",3,"multiple","",3,"ngNoCva",""],["select","formControl","",3,"multiple","",3,"ngNoCva",""],["select","ngModel","",3,"multiple","",3,"ngNoCva",""]],hostBindings:function(i,o){i&1&&k("change",function(g){return o.onChange(g.target.value)})("blur",function(){return o.onTouched()})},inputs:{compareWith:"compareWith"},standalone:!1,features:[O([Bo]),D]})}return n})(),yi=(()=>{class n{_element;_renderer;_select;id;constructor(e,i,o){this._element=e,this._renderer=i,this._select=o,this._select&&(this.id=this._select._registerOption())}set ngValue(e){this._select!=null&&(this._select._optionMap.set(this.id,e),this._setElementValue(bi(this.id,e)),this._select._writeValueAfterRender())}set value(e){this._setElementValue(e),this._select?._writeValueAfterRender()}_setElementValue(e){this._renderer.setProperty(this._element.nativeElement,"value",e)}ngOnDestroy(){this._select?._optionMap.delete(this.id),this._select?._writeValueAfterRender()}static \u0275fac=function(i){return new(i||n)(S(he),S(_e),S(xt,9))};static \u0275dir=I({type:n,selectors:[["option"]],inputs:{ngValue:"ngValue",value:"value"},standalone:!1})}return n})(),qn=Symbol("negativeZero"),Po={provide:Ue,useExisting:re(()=>vi),multi:!0};function Hn(n,t){return n==null?`${t}`:(typeof t=="string"&&(t=`'${t}'`),t&&typeof t=="object"&&(t="Object"),`${n}: ${t}`.slice(0,50))}function Ro(n){return n.split(":")[0]}var vi=(()=>{class n extends yt{value;_optionMap=new Map;_idCounter=0;set compareWith(e){this._compareWith=e}_compareWith=Object.is;writeValue(e){this.value=e;let i;if(Array.isArray(e)){let o=this._getOptionIds(e);i=(r,g)=>{r._setSelected(o.has(g))}}else i=o=>{o._setSelected(!1)};this._optionMap.forEach(i)}registerOnChange(e){this.onChange=i=>{let o=[],r=i.selectedOptions;if(r!==void 0){let g=r;for(let x=0;x<g.length;x++){let $=g[x],oe=this._getOptionValue($.value);o.push(oe)}}else{let g=i.options;for(let x=0;x<g.length;x++){let $=g[x];if($.selected){let oe=this._getOptionValue($.value);o.push(oe)}}}this.value=o,e(o)}}_registerOption(e){let i=(this._idCounter++).toString();return this._optionMap.set(i,e),i}_getOptionIds(e){if(this._compareWith!==Object.is||e.length<2)return new Set(e.map(r=>this._getOptionId(r)).filter(r=>r!==null));let i=new Set;e.forEach(r=>i.add(r===0&&Object.is(r,-0)?qn:r));let o=new Set;for(let[r,g]of this._optionMap){if(i.size===0)break;let x=g._value,$=x===0&&Object.is(x,-0)?qn:x;i.delete($)&&o.add(r)}return o}_getOptionId(e){for(let i of this._optionMap.keys())if(this._compareWith(this._optionMap.get(i)._value,e))return i;return null}_getOptionValue(e){let i=Ro(e);return this._optionMap.has(i)?this._optionMap.get(i)._value:e}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(n)))(o||n)}})();static \u0275dir=I({type:n,selectors:[["select","multiple","","formControlName","",3,"ngNoCva",""],["select","multiple","","formControl","",3,"ngNoCva",""],["select","multiple","","ngModel","",3,"ngNoCva",""]],hostBindings:function(i,o){i&1&&k("change",function(g){return o.onChange(g.target)})("blur",function(){return o.onTouched()})},inputs:{compareWith:"compareWith"},standalone:!1,features:[O([Po]),D]})}return n})(),_i=(()=>{class n{_element;_renderer;_select;id;_value;constructor(e,i,o){this._element=e,this._renderer=i,this._select=o,this._select&&(this.id=this._select._registerOption(this))}set ngValue(e){this._select!=null&&(this._value=e,this._setElementValue(Hn(this.id,e)),this._select.writeValue(this._select.value))}set value(e){this._select?(this._value=e,this._setElementValue(Hn(this.id,e)),this._select.writeValue(this._select.value)):this._setElementValue(e)}_setElementValue(e){this._renderer.setProperty(this._element.nativeElement,"value",e)}_setSelected(e){this._renderer.setProperty(this._element.nativeElement,"selected",e)}ngOnDestroy(){this._select&&(this._select._optionMap.delete(this.id),this._select.writeValue(this._select.value))}static \u0275fac=function(i){return new(i||n)(S(he),S(_e),S(vi,9))};static \u0275dir=I({type:n,selectors:[["option"]],inputs:{ngValue:"ngValue",value:"value"},standalone:!1})}return n})();var jo=(()=>{class n{static \u0275fac=function(i){return new(i||n)};static \u0275mod=Y({type:n});static \u0275inj=X({})}return n})();function zn(n){return!!n&&(n.asyncValidators!==void 0||n.validators!==void 0||n.updateOn!==void 0)}var Ci=(()=>{class n{useNonNullable=!1;get nonNullable(){let e=new n;return e.useNonNullable=!0,e}group(e,i=null){let o=this._reduceControls(e),r={};return zn(i)?r=i:i!==null&&(r.validators=i.validator,r.asyncValidators=i.asyncValidator),new bt(o,r)}record(e,i=null){let o=this._reduceControls(e);return new Tt(o,i)}control(e,i,o){let r={};return this.useNonNullable?(zn(i)?r=i:(r.validators=i,r.asyncValidators=o),new dt(e,z(U({},r),{nonNullable:!0}))):new dt(e,i,o)}array(e,i,o){let r=e.map(g=>this._createControl(g));return new Bt(r,i,o)}_reduceControls(e){let i={};return Object.keys(e).forEach(o=>{i[o]=this._createControl(e[o])}),i}_createControl(e){if(e instanceof dt)return e;if(e instanceof Se)return e;if(Array.isArray(e)){let i=e[0],o=e.length>1?e[1]:null,r=e.length>2?e[2]:null;return this.control(i,o,r)}else return this.control(e)}static \u0275fac=function(i){return new(i||n)};static \u0275prov=an({token:n,factory:n.\u0275fac})}return n})();var xi=(()=>{class n{static withConfig(e){return{ngModule:n,providers:[{provide:mi,useValue:e.warnOnNgModelWithFormControl??"always"},{provide:ui,useValue:e.callSetDisabledState??Lt}]}}static \u0275fac=function(i){return new(i||n)};static \u0275mod=Y({type:n});static \u0275inj=X({imports:[jo]})}return n})();var Lo={root:"p-fluid"},Di=class qe extends ne{name="fluid";classes=Lo;static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(qe)))(o||qe)}})();static \u0275prov=W({token:qe,factory:qe.\u0275fac})};var Ii=new L("FLUID_INSTANCE"),Dt=class Ne extends Z{componentName="Fluid";$pcFluid=_(Ii,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=_(j,{self:!0});_componentStyle=_(Di);onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptms(["host","root"]))}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(Ne)))(o||Ne)}})();static \u0275cmp=(function(){let e=["*"];return te({type:Ne,selectors:[["p-fluid"]],hostVars:2,hostBindings:function(o,r){o&2&&G(r.cx("root"))},features:[O([Di,{provide:Ii,useExisting:Ne},{provide:ue,useExisting:Ne}]),le([j]),D],ngContentSelectors:e,decls:1,vars:0,template:function(o,r){o&1&&(et(),tt(0))},dependencies:[Cn],encapsulation:2})})()};var Mi=`
    .p-ink {
        display: block;
        position: absolute;
        background: dt('ripple.background');
        border-radius: 100%;
        transform: scale(0);
        pointer-events: none;
    }

    .p-ink-active {
        animation: ripple 0.4s linear;
    }

    @keyframes ripple {
        100% {
            opacity: 0;
            transform: scale(2.5);
        }
    }
`;var Go=`
    ${Mi}

    /* For PrimeNG */
    .p-ripple {
        overflow: hidden;
        position: relative;
    }

    .p-ripple-disabled .p-ink {
        display: none !important;
    }

    @keyframes ripple {
        100% {
            opacity: 0;
            transform: scale(2.5);
        }
    }
`,Uo={root:"p-ink"},Si=class He extends ne{name="ripple";style=Go;classes=Uo;static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(He)))(o||He)}})();static \u0275prov=W({token:He,factory:He.\u0275fac})};var Ni=class zt extends Z{componentName="Ripple";_componentStyle=_(Si);animationListener;mouseDownListener;timeout;constructor(){super(),se(()=>{rt(this.platformId)&&(this.config.ripple()?R(()=>{this.getInk()||(this.create(),this.mouseDownListener=this.renderer.listen(this.el.nativeElement,"mousedown",this.onMouseDown.bind(this)))}):this.remove())})}onMouseDown(e){let i=this.getInk();if(!i||this.document.defaultView?.getComputedStyle(i,null).display==="none")return;if(this.$unstyled()||Re(i,this.pcn("p-ink-active")),i.setAttribute("data-p-ink-active","false"),!At(i)&&!Et(i)){let x=Math.max(En(this.el.nativeElement),kn(this.el.nativeElement));i.style.height=x+"px",i.style.width=x+"px"}let o=Fn(this.el.nativeElement),r=e.pageX-o.left+this.document.body.scrollTop-Et(i)/2,g=e.pageY-o.top+this.document.body.scrollLeft-At(i)/2;this.renderer.setStyle(i,"top",g+"px"),this.renderer.setStyle(i,"left",r+"px"),this.$unstyled()||An(i,this.pcn("p-ink-active")),i.setAttribute("data-p-ink-active","true"),this.timeout=setTimeout(()=>{let x=this.getInk();x&&(this.$unstyled()||Re(x,this.pcn("p-ink-active")),x.setAttribute("data-p-ink-active","false"))},401)}getInk(){let e=this.el.nativeElement.children;for(let i=0;i<e.length;i++)if(e[i].getAttribute("data-p-ink")==="true")return e[i];return null}resetInk(){let e=this.getInk();e&&(this.$unstyled()||Re(e,this.pcn("p-ink-active")),e.setAttribute("data-p-ink-active","false"))}onAnimationEnd(e){this.timeout&&clearTimeout(this.timeout),this.$unstyled()||Re(e.currentTarget,this.pcn("p-ink-active")),e.currentTarget.setAttribute("data-p-ink-active","false")}create(){let e=this.renderer.createElement("span");this.renderer.addClass(e,this.pcn("p-ink")),this.renderer.appendChild(this.el.nativeElement,e),this.renderer.setAttribute(e,"data-p-ink","true"),this.renderer.setAttribute(e,"data-p-ink-active","false"),this.renderer.setAttribute(e,"aria-hidden","true"),this.renderer.setAttribute(e,"role","presentation"),this.animationListener||(this.animationListener=this.renderer.listen(e,"animationend",this.onAnimationEnd.bind(this)))}remove(){let e=this.getInk();e&&(this.mouseDownListener&&this.mouseDownListener(),this.animationListener&&this.animationListener(),this.mouseDownListener=null,this.animationListener=null,wn(e))}onDestroy(){this.config&&this.config.ripple()&&this.remove()}static \u0275fac=function(i){return new(i||zt)};static \u0275dir=I({type:zt,selectors:[["","pRipple",""]],hostVars:2,hostBindings:function(i,o){i&2&&G(o.pcn("p-ripple"))},features:[O([Si]),D]})};var Vi=`
    .p-button {
        display: inline-flex;
        cursor: pointer;
        user-select: none;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        position: relative;
        color: dt('button.primary.color');
        background: dt('button.primary.background');
        border: 1px solid dt('button.primary.border.color');
        padding: dt('button.padding.y') dt('button.padding.x');
        font-size: dt('button.font.size');
        font-weight: dt('button.label.font.weight');
        transition:
            background dt('button.transition.duration'),
            color dt('button.transition.duration'),
            border-color dt('button.transition.duration'),
            outline-color dt('button.transition.duration'),
            box-shadow dt('button.transition.duration');
        border-radius: dt('button.border.radius');
        outline-color: transparent;
        gap: dt('button.gap');
    }

    .p-button:disabled {
        cursor: default;
    }

    .p-button-icon-right {
        order: 1;
    }

    .p-button-icon-right:dir(rtl) {
        order: -1;
    }

    .p-button:not(.p-button-vertical) .p-button-icon:not(.p-button-icon-right):dir(rtl) {
        order: 1;
    }

    .p-button-icon-bottom {
        order: 2;
    }

    .p-button-icon-only {
        width: dt('button.icon.only.width');
        padding-inline-start: 0;
        padding-inline-end: 0;
        gap: 0;
    }

    .p-button-icon-only.p-button-rounded {
        border-radius: 50%;
        height: dt('button.icon.only.width');
    }

    .p-button-icon-only .p-button-label {
        visibility: hidden;
        width: 0;
    }

    .p-button-icon-only::after {
        content: "\xA0";
        visibility: hidden;
        width: 0;
    }

    .p-button-sm {
        font-size: dt('button.sm.font.size');
        padding: dt('button.sm.padding.y') dt('button.sm.padding.x');
    }

    .p-button-sm .p-button-icon {
        font-size: dt('button.sm.font.size');
    }

    .p-button-sm.p-button-icon-only {
        width: dt('button.sm.icon.only.width');
    }

    .p-button-sm.p-button-icon-only.p-button-rounded {
        height: dt('button.sm.icon.only.width');
    }

    .p-button-lg {
        font-size: dt('button.lg.font.size');
        padding: dt('button.lg.padding.y') dt('button.lg.padding.x');
    }

    .p-button-lg .p-button-icon {
        font-size: dt('button.lg.font.size');
    }

    .p-button-lg.p-button-icon-only {
        width: dt('button.lg.icon.only.width');
    }

    .p-button-lg.p-button-icon-only.p-button-rounded {
        height: dt('button.lg.icon.only.width');
    }

    .p-button-vertical {
        flex-direction: column;
    }

    .p-button-label {
        font-weight: dt('button.label.font.weight');
    }

    .p-button-fluid {
        width: 100%;
    }

    .p-button-fluid.p-button-icon-only {
        width: dt('button.icon.only.width');
    }

    .p-button:not(:disabled):hover {
        background: dt('button.primary.hover.background');
        border: 1px solid dt('button.primary.hover.border.color');
        color: dt('button.primary.hover.color');
    }

    .p-button:not(:disabled):active {
        background: dt('button.primary.active.background');
        border: 1px solid dt('button.primary.active.border.color');
        color: dt('button.primary.active.color');
    }

    .p-button:focus-visible {
        box-shadow: dt('button.primary.focus.ring.shadow');
        outline: dt('button.focus.ring.width') dt('button.focus.ring.style') dt('button.primary.focus.ring.color');
        outline-offset: dt('button.focus.ring.offset');
    }

    .p-button .p-badge {
        min-width: dt('button.badge.size');
        height: dt('button.badge.size');
        line-height: dt('button.badge.size');
    }

    .p-button-raised {
        box-shadow: dt('button.raised.shadow');
    }

    .p-button-rounded {
        border-radius: dt('button.rounded.border.radius');
    }

    .p-button-secondary {
        background: dt('button.secondary.background');
        border: 1px solid dt('button.secondary.border.color');
        color: dt('button.secondary.color');
    }

    .p-button-secondary:not(:disabled):hover {
        background: dt('button.secondary.hover.background');
        border: 1px solid dt('button.secondary.hover.border.color');
        color: dt('button.secondary.hover.color');
    }

    .p-button-secondary:not(:disabled):active {
        background: dt('button.secondary.active.background');
        border: 1px solid dt('button.secondary.active.border.color');
        color: dt('button.secondary.active.color');
    }

    .p-button-secondary:focus-visible {
        outline-color: dt('button.secondary.focus.ring.color');
        box-shadow: dt('button.secondary.focus.ring.shadow');
    }

    .p-button-success {
        background: dt('button.success.background');
        border: 1px solid dt('button.success.border.color');
        color: dt('button.success.color');
    }

    .p-button-success:not(:disabled):hover {
        background: dt('button.success.hover.background');
        border: 1px solid dt('button.success.hover.border.color');
        color: dt('button.success.hover.color');
    }

    .p-button-success:not(:disabled):active {
        background: dt('button.success.active.background');
        border: 1px solid dt('button.success.active.border.color');
        color: dt('button.success.active.color');
    }

    .p-button-success:focus-visible {
        outline-color: dt('button.success.focus.ring.color');
        box-shadow: dt('button.success.focus.ring.shadow');
    }

    .p-button-info {
        background: dt('button.info.background');
        border: 1px solid dt('button.info.border.color');
        color: dt('button.info.color');
    }

    .p-button-info:not(:disabled):hover {
        background: dt('button.info.hover.background');
        border: 1px solid dt('button.info.hover.border.color');
        color: dt('button.info.hover.color');
    }

    .p-button-info:not(:disabled):active {
        background: dt('button.info.active.background');
        border: 1px solid dt('button.info.active.border.color');
        color: dt('button.info.active.color');
    }

    .p-button-info:focus-visible {
        outline-color: dt('button.info.focus.ring.color');
        box-shadow: dt('button.info.focus.ring.shadow');
    }

    .p-button-warn {
        background: dt('button.warn.background');
        border: 1px solid dt('button.warn.border.color');
        color: dt('button.warn.color');
    }

    .p-button-warn:not(:disabled):hover {
        background: dt('button.warn.hover.background');
        border: 1px solid dt('button.warn.hover.border.color');
        color: dt('button.warn.hover.color');
    }

    .p-button-warn:not(:disabled):active {
        background: dt('button.warn.active.background');
        border: 1px solid dt('button.warn.active.border.color');
        color: dt('button.warn.active.color');
    }

    .p-button-warn:focus-visible {
        outline-color: dt('button.warn.focus.ring.color');
        box-shadow: dt('button.warn.focus.ring.shadow');
    }

    .p-button-help {
        background: dt('button.help.background');
        border: 1px solid dt('button.help.border.color');
        color: dt('button.help.color');
    }

    .p-button-help:not(:disabled):hover {
        background: dt('button.help.hover.background');
        border: 1px solid dt('button.help.hover.border.color');
        color: dt('button.help.hover.color');
    }

    .p-button-help:not(:disabled):active {
        background: dt('button.help.active.background');
        border: 1px solid dt('button.help.active.border.color');
        color: dt('button.help.active.color');
    }

    .p-button-help:focus-visible {
        outline-color: dt('button.help.focus.ring.color');
        box-shadow: dt('button.help.focus.ring.shadow');
    }

    .p-button-danger {
        background: dt('button.danger.background');
        border: 1px solid dt('button.danger.border.color');
        color: dt('button.danger.color');
    }

    .p-button-danger:not(:disabled):hover {
        background: dt('button.danger.hover.background');
        border: 1px solid dt('button.danger.hover.border.color');
        color: dt('button.danger.hover.color');
    }

    .p-button-danger:not(:disabled):active {
        background: dt('button.danger.active.background');
        border: 1px solid dt('button.danger.active.border.color');
        color: dt('button.danger.active.color');
    }

    .p-button-danger:focus-visible {
        outline-color: dt('button.danger.focus.ring.color');
        box-shadow: dt('button.danger.focus.ring.shadow');
    }

    .p-button-contrast {
        background: dt('button.contrast.background');
        border: 1px solid dt('button.contrast.border.color');
        color: dt('button.contrast.color');
    }

    .p-button-contrast:not(:disabled):hover {
        background: dt('button.contrast.hover.background');
        border: 1px solid dt('button.contrast.hover.border.color');
        color: dt('button.contrast.hover.color');
    }

    .p-button-contrast:not(:disabled):active {
        background: dt('button.contrast.active.background');
        border: 1px solid dt('button.contrast.active.border.color');
        color: dt('button.contrast.active.color');
    }

    .p-button-contrast:focus-visible {
        outline-color: dt('button.contrast.focus.ring.color');
        box-shadow: dt('button.contrast.focus.ring.shadow');
    }

    .p-button-outlined {
        background: transparent;
        border-color: dt('button.outlined.primary.border.color');
        color: dt('button.outlined.primary.color');
    }

    .p-button-outlined:not(:disabled):hover {
        background: dt('button.outlined.primary.hover.background');
        border-color: dt('button.outlined.primary.border.color');
        color: dt('button.outlined.primary.color');
    }

    .p-button-outlined:not(:disabled):active {
        background: dt('button.outlined.primary.active.background');
        border-color: dt('button.outlined.primary.border.color');
        color: dt('button.outlined.primary.color');
    }

    .p-button-outlined.p-button-secondary {
        border-color: dt('button.outlined.secondary.border.color');
        color: dt('button.outlined.secondary.color');
    }

    .p-button-outlined.p-button-secondary:not(:disabled):hover {
        background: dt('button.outlined.secondary.hover.background');
        border-color: dt('button.outlined.secondary.border.color');
        color: dt('button.outlined.secondary.color');
    }

    .p-button-outlined.p-button-secondary:not(:disabled):active {
        background: dt('button.outlined.secondary.active.background');
        border-color: dt('button.outlined.secondary.border.color');
        color: dt('button.outlined.secondary.color');
    }

    .p-button-outlined.p-button-success {
        border-color: dt('button.outlined.success.border.color');
        color: dt('button.outlined.success.color');
    }

    .p-button-outlined.p-button-success:not(:disabled):hover {
        background: dt('button.outlined.success.hover.background');
        border-color: dt('button.outlined.success.border.color');
        color: dt('button.outlined.success.color');
    }

    .p-button-outlined.p-button-success:not(:disabled):active {
        background: dt('button.outlined.success.active.background');
        border-color: dt('button.outlined.success.border.color');
        color: dt('button.outlined.success.color');
    }

    .p-button-outlined.p-button-info {
        border-color: dt('button.outlined.info.border.color');
        color: dt('button.outlined.info.color');
    }

    .p-button-outlined.p-button-info:not(:disabled):hover {
        background: dt('button.outlined.info.hover.background');
        border-color: dt('button.outlined.info.border.color');
        color: dt('button.outlined.info.color');
    }

    .p-button-outlined.p-button-info:not(:disabled):active {
        background: dt('button.outlined.info.active.background');
        border-color: dt('button.outlined.info.border.color');
        color: dt('button.outlined.info.color');
    }

    .p-button-outlined.p-button-warn {
        border-color: dt('button.outlined.warn.border.color');
        color: dt('button.outlined.warn.color');
    }

    .p-button-outlined.p-button-warn:not(:disabled):hover {
        background: dt('button.outlined.warn.hover.background');
        border-color: dt('button.outlined.warn.border.color');
        color: dt('button.outlined.warn.color');
    }

    .p-button-outlined.p-button-warn:not(:disabled):active {
        background: dt('button.outlined.warn.active.background');
        border-color: dt('button.outlined.warn.border.color');
        color: dt('button.outlined.warn.color');
    }

    .p-button-outlined.p-button-help {
        border-color: dt('button.outlined.help.border.color');
        color: dt('button.outlined.help.color');
    }

    .p-button-outlined.p-button-help:not(:disabled):hover {
        background: dt('button.outlined.help.hover.background');
        border-color: dt('button.outlined.help.border.color');
        color: dt('button.outlined.help.color');
    }

    .p-button-outlined.p-button-help:not(:disabled):active {
        background: dt('button.outlined.help.active.background');
        border-color: dt('button.outlined.help.border.color');
        color: dt('button.outlined.help.color');
    }

    .p-button-outlined.p-button-danger {
        border-color: dt('button.outlined.danger.border.color');
        color: dt('button.outlined.danger.color');
    }

    .p-button-outlined.p-button-danger:not(:disabled):hover {
        background: dt('button.outlined.danger.hover.background');
        border-color: dt('button.outlined.danger.border.color');
        color: dt('button.outlined.danger.color');
    }

    .p-button-outlined.p-button-danger:not(:disabled):active {
        background: dt('button.outlined.danger.active.background');
        border-color: dt('button.outlined.danger.border.color');
        color: dt('button.outlined.danger.color');
    }

    .p-button-outlined.p-button-contrast {
        border-color: dt('button.outlined.contrast.border.color');
        color: dt('button.outlined.contrast.color');
    }

    .p-button-outlined.p-button-contrast:not(:disabled):hover {
        background: dt('button.outlined.contrast.hover.background');
        border-color: dt('button.outlined.contrast.border.color');
        color: dt('button.outlined.contrast.color');
    }

    .p-button-outlined.p-button-contrast:not(:disabled):active {
        background: dt('button.outlined.contrast.active.background');
        border-color: dt('button.outlined.contrast.border.color');
        color: dt('button.outlined.contrast.color');
    }

    .p-button-outlined.p-button-plain {
        border-color: dt('button.outlined.plain.border.color');
        color: dt('button.outlined.plain.color');
    }

    .p-button-outlined.p-button-plain:not(:disabled):hover {
        background: dt('button.outlined.plain.hover.background');
        border-color: dt('button.outlined.plain.border.color');
        color: dt('button.outlined.plain.color');
    }

    .p-button-outlined.p-button-plain:not(:disabled):active {
        background: dt('button.outlined.plain.active.background');
        border-color: dt('button.outlined.plain.border.color');
        color: dt('button.outlined.plain.color');
    }

    .p-button-text {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.primary.color');
    }

    .p-button-text:not(:disabled):hover {
        background: dt('button.text.primary.hover.background');
        border-color: transparent;
        color: dt('button.text.primary.color');
    }

    .p-button-text:not(:disabled):active {
        background: dt('button.text.primary.active.background');
        border-color: transparent;
        color: dt('button.text.primary.color');
    }

    .p-button-text.p-button-secondary {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.secondary.color');
    }

    .p-button-text.p-button-secondary:not(:disabled):hover {
        background: dt('button.text.secondary.hover.background');
        border-color: transparent;
        color: dt('button.text.secondary.color');
    }

    .p-button-text.p-button-secondary:not(:disabled):active {
        background: dt('button.text.secondary.active.background');
        border-color: transparent;
        color: dt('button.text.secondary.color');
    }

    .p-button-text.p-button-success {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.success.color');
    }

    .p-button-text.p-button-success:not(:disabled):hover {
        background: dt('button.text.success.hover.background');
        border-color: transparent;
        color: dt('button.text.success.color');
    }

    .p-button-text.p-button-success:not(:disabled):active {
        background: dt('button.text.success.active.background');
        border-color: transparent;
        color: dt('button.text.success.color');
    }

    .p-button-text.p-button-info {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.info.color');
    }

    .p-button-text.p-button-info:not(:disabled):hover {
        background: dt('button.text.info.hover.background');
        border-color: transparent;
        color: dt('button.text.info.color');
    }

    .p-button-text.p-button-info:not(:disabled):active {
        background: dt('button.text.info.active.background');
        border-color: transparent;
        color: dt('button.text.info.color');
    }

    .p-button-text.p-button-warn {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.warn.color');
    }

    .p-button-text.p-button-warn:not(:disabled):hover {
        background: dt('button.text.warn.hover.background');
        border-color: transparent;
        color: dt('button.text.warn.color');
    }

    .p-button-text.p-button-warn:not(:disabled):active {
        background: dt('button.text.warn.active.background');
        border-color: transparent;
        color: dt('button.text.warn.color');
    }

    .p-button-text.p-button-help {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.help.color');
    }

    .p-button-text.p-button-help:not(:disabled):hover {
        background: dt('button.text.help.hover.background');
        border-color: transparent;
        color: dt('button.text.help.color');
    }

    .p-button-text.p-button-help:not(:disabled):active {
        background: dt('button.text.help.active.background');
        border-color: transparent;
        color: dt('button.text.help.color');
    }

    .p-button-text.p-button-danger {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.danger.color');
    }

    .p-button-text.p-button-danger:not(:disabled):hover {
        background: dt('button.text.danger.hover.background');
        border-color: transparent;
        color: dt('button.text.danger.color');
    }

    .p-button-text.p-button-danger:not(:disabled):active {
        background: dt('button.text.danger.active.background');
        border-color: transparent;
        color: dt('button.text.danger.color');
    }

    .p-button-text.p-button-contrast {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.contrast.color');
    }

    .p-button-text.p-button-contrast:not(:disabled):hover {
        background: dt('button.text.contrast.hover.background');
        border-color: transparent;
        color: dt('button.text.contrast.color');
    }

    .p-button-text.p-button-contrast:not(:disabled):active {
        background: dt('button.text.contrast.active.background');
        border-color: transparent;
        color: dt('button.text.contrast.color');
    }

    .p-button-text.p-button-plain {
        background: transparent;
        border-color: transparent;
        color: dt('button.text.plain.color');
    }

    .p-button-text.p-button-plain:not(:disabled):hover {
        background: dt('button.text.plain.hover.background');
        border-color: transparent;
        color: dt('button.text.plain.color');
    }

    .p-button-text.p-button-plain:not(:disabled):active {
        background: dt('button.text.plain.active.background');
        border-color: transparent;
        color: dt('button.text.plain.color');
    }

    .p-button-link {
        background: transparent;
        border-color: transparent;
        color: dt('button.link.color');
    }

    .p-button-link:not(:disabled):hover {
        background: transparent;
        border-color: transparent;
        color: dt('button.link.hover.color');
    }

    .p-button-link:not(:disabled):hover .p-button-label {
        text-decoration: underline;
    }

    .p-button-link:not(:disabled):active {
        background: transparent;
        border-color: transparent;
        color: dt('button.link.active.color');
    }
`;var Ai={name:"spinner",meta:{tags:["spinner","loading","process","wait","buffering"]},svg:{xmlns:"http://www.w3.org/2000/svg",width:20,height:20,viewBox:"0 0 20 20",fill:"none"},nodes:[["path",{d:"M1 10C1 5.02579 5.02579 1 10 1C12.3905 1 14.562 1.9393 16.1738 3.45312C16.4756 3.73669 16.4905 4.21178 16.207 4.51367C15.9235 4.81558 15.4484 4.83039 15.1465 4.54688C13.7983 3.2807 11.9895 2.5 10 2.5C5.85421 2.5 2.5 5.85421 2.5 10C2.5 14.1458 5.85421 17.5 10 17.5C14.1458 17.5 17.5 14.1458 17.5 10C17.5 9.58579 17.8358 9.25 18.25 9.25C18.6642 9.25 19 9.58579 19 10C19 14.9742 14.9742 19 10 19C5.02579 19 1 14.9742 1 10Z",fill:"currentColor",key:"p4wko0"}]]};var Ei=(()=>{class n extends Bn{constructor(){super(),this._icon=Ai}static \u0275fac=function(i){return new(i||n)};static \u0275cmp=(function(){let e=(C,w)=>w[1].key||C;function i(C,w){if(C&1&&(ee(),de(0,"path")),C&2){let u=m().$implicit;V("d",u[1].d)("fill",u[1].fill)("fill-opacity",u[1].fillOpacity)("fill-rule",u[1].fillRule)("clip-rule",u[1].clipRule)("stroke",u[1].stroke)("stroke-width",u[1].strokeWidth)("stroke-opacity",u[1].strokeOpacity)("opacity",u[1].opacity)}}function o(C,w){if(C&1&&(ee(),de(0,"circle")),C&2){let u=m().$implicit;V("cx",u[1].cx)("cy",u[1].cy)("r",u[1].r)("fill",u[1].fill)("fill-opacity",u[1].fillOpacity)("opacity",u[1].opacity)}}function r(C,w){if(C&1&&(ee(),de(0,"rect")),C&2){let u=m().$implicit;V("x",u[1].x)("y",u[1].y)("width",u[1].width)("height",u[1].height)("rx",u[1].rx)("ry",u[1].ry)("fill",u[1].fill)("fill-opacity",u[1].fillOpacity)("opacity",u[1].opacity)}}function g(C,w){if(C&1&&(ee(),de(0,"line")),C&2){let u=m().$implicit;V("x1",u[1].x1)("y1",u[1].y1)("x2",u[1].x2)("y2",u[1].y2)("stroke",u[1].stroke)("stroke-opacity",u[1].strokeOpacity)("opacity",u[1].opacity)}}function x(C,w){if(C&1&&(ee(),de(0,"polyline")),C&2){let u=m().$implicit;V("points",u[1].points)("fill",u[1].fill)("fill-opacity",u[1].fillOpacity)("opacity",u[1].opacity)}}function $(C,w){if(C&1&&(ee(),de(0,"polygon")),C&2){let u=m().$implicit;V("points",u[1].points)("fill",u[1].fill)("fill-opacity",u[1].fillOpacity)("opacity",u[1].opacity)}}function oe(C,w){if(C&1&&(ee(),de(0,"ellipse")),C&2){let u=m().$implicit;V("cx",u[1].cx)("cy",u[1].cy)("rx",u[1].rx)("ry",u[1].ry)("fill",u[1].fill)("fill-opacity",u[1].fillOpacity)("opacity",u[1].opacity)}}function be(C,w){if(C&1&&A(0,i,1,9,"path")(1,o,1,6,"circle")(2,r,1,9,"rect")(3,g,1,7,"line")(4,x,1,4,"polyline")(5,$,1,4,"polygon")(6,oe,1,7,"ellipse"),C&2){let u,Ee=w.$implicit;E((u=Ee[0])==="path"?0:u==="circle"?1:u==="rect"?2:u==="line"?3:u==="polyline"?4:u==="polygon"?5:u==="ellipse"?6:-1)}}return te({type:n,selectors:[["svg","data-p-icon","spinner"]],features:[D],decls:2,vars:0,template:function(w,u){w&1&&Te(0,be,7,1,null,null,e),w&2&&Be(u.iconNodes())},encapsulation:2,changeDetection:1})})()}return n})();var Fi=class It extends Z{autofocus=f(!1,{alias:"pAutoFocus",transform:F});focused=!1;host=_(he);onAfterContentChecked(){this.autofocus()===!1?this.host.nativeElement.removeAttribute("autofocus"):this.host.nativeElement.setAttribute("autofocus",!0),this.focused||this.autoFocus()}onAfterViewChecked(){this.focused||this.autoFocus()}autoFocus(){rt(this.platformId)&&this.autofocus()&&setTimeout(()=>{let e=Tn.getFocusableElements(this.host?.nativeElement);e.length===0&&this.host.nativeElement.focus(),e.length>0&&e[0].focus(),this.focused=!0})}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(It)))(o||It)}})();static \u0275dir=I({type:It,selectors:[["","pAutoFocus",""]],inputs:{autofocus:[1,"pAutoFocus","autofocus"]},features:[D]})};var ki=`
    .p-badge {
        display: inline-flex;
        border-radius: dt('badge.border.radius');
        align-items: center;
        justify-content: center;
        padding: dt('badge.padding');
        background: dt('badge.primary.background');
        color: dt('badge.primary.color');
        font-size: dt('badge.font.size');
        font-weight: dt('badge.font.weight');
        min-width: dt('badge.min.width');
        height: dt('badge.height');
    }

    .p-badge-dot {
        width: dt('badge.dot.size');
        min-width: dt('badge.dot.size');
        height: dt('badge.dot.size');
        border-radius: 50%;
        padding: 0;
    }

    .p-badge-circle {
        padding: 0;
        border-radius: 50%;
    }

    .p-badge-secondary {
        background: dt('badge.secondary.background');
        color: dt('badge.secondary.color');
    }

    .p-badge-success {
        background: dt('badge.success.background');
        color: dt('badge.success.color');
    }

    .p-badge-info {
        background: dt('badge.info.background');
        color: dt('badge.info.color');
    }

    .p-badge-warn {
        background: dt('badge.warn.background');
        color: dt('badge.warn.color');
    }

    .p-badge-danger {
        background: dt('badge.danger.background');
        color: dt('badge.danger.color');
    }

    .p-badge-contrast {
        background: dt('badge.contrast.background');
        color: dt('badge.contrast.color');
    }

    .p-badge-sm {
        font-size: dt('badge.sm.font.size');
        min-width: dt('badge.sm.min.width');
        height: dt('badge.sm.height');
    }

    .p-badge-lg {
        font-size: dt('badge.lg.font.size');
        min-width: dt('badge.lg.min.width');
        height: dt('badge.lg.height');
    }

    .p-badge-xl {
        font-size: dt('badge.xl.font.size');
        min-width: dt('badge.xl.min.width');
        height: dt('badge.xl.height');
    }
`;var qo=`
    ${ki}
`,Ho={root:({instance:n})=>{let t=n.value(),e=n.size(),i=n.badgeSize(),o=n.severity();return["p-badge p-component",{"p-badge-circle":at(t)&&String(t).length===1,"p-badge-dot":Vn(t),"p-badge-sm":e==="small"||i==="small","p-badge-lg":e==="large"||i==="large","p-badge-xl":e==="xlarge"||i==="xlarge","p-badge-info":o==="info","p-badge-success":o==="success","p-badge-warn":o==="warn","p-badge-danger":o==="danger","p-badge-secondary":o==="secondary","p-badge-contrast":o==="contrast"}]}},wi=class ze extends ne{name="badge";style=qo;classes=Ho;static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(ze)))(o||ze)}})();static \u0275prov=W({token:ze,factory:ze.\u0275fac})};var Ti=new L("BADGE_INSTANCE"),Yt=class Ve extends Z{componentName="Badge";$pcBadge=_(Ti,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=_(j,{self:!0});badgeSize=f();size=f();severity=f();value=f();badgeDisabled=f(!1,{transform:F});_componentStyle=_(wi);displayStyle=y(()=>this.badgeDisabled()?"none":null);dataP=y(()=>{let e=this.value(),i=this.severity(),o=this.size();return this.cn({circle:e!=null&&String(e).length===1,empty:e==null,disabled:this.badgeDisabled(),[i]:i,[o]:o})});onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptms(["host","root"]))}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(Ve)))(o||Ve)}})();static \u0275cmp=te({type:Ve,selectors:[["p-badge"]],hostVars:5,hostBindings:function(i,o){i&2&&(V("data-p",o.dataP()),G(o.cx("root")),hn("display",o.displayStyle()))},inputs:{badgeSize:[1,"badgeSize"],size:[1,"size"],severity:[1,"severity"],value:[1,"value"],badgeDisabled:[1,"badgeDisabled"]},features:[O([wi,{provide:Ti,useExisting:Ve},{provide:ue,useExisting:Ve}]),le([j]),D],decls:1,vars:1,template:function(i,o){i&1&&p(0),i&2&&b(o.value())},dependencies:[st],encapsulation:2})},Bi=class Xt{static \u0275fac=function(i){return new(i||Xt)};static \u0275mod=Y({type:Xt});static \u0275inj=X({imports:[Yt,st,st]})};var Wo={root:({instance:n})=>{let t=n.hasIcon(),e=n.label(),i=n.buttonProps(),o=n.loading(),r=n.link(),g=n.severity(),x=n.raised(),$=n.rounded(),oe=n.text(),be=n.variant(),C=n.outlined(),w=n.size(),u=n.plain(),Ee=n.badge(),Nt=n.hasFluid(),Ze=n.iconPos();return["p-button p-component",{"p-button-icon-only":t&&!e&&!i?.label&&!Ee,"p-button-vertical":(Ze==="top"||Ze==="bottom")&&e,"p-button-loading":o||i?.loading,"p-button-link":r||i?.link,[`p-button-${g||i?.severity}`]:g||i?.severity,"p-button-raised":x||i?.raised,"p-button-rounded":$||i?.rounded,"p-button-text":oe||be==="text"||i?.text||i?.variant==="text","p-button-outlined":C||be==="outlined"||i?.outlined||i?.variant==="outlined","p-button-sm":w==="small"||i?.size==="small","p-button-lg":w==="large"||i?.size==="large","p-button-plain":u||i?.plain,"p-button-fluid":Nt}]},loadingIcon:"p-button-loading-icon",icon:({instance:n})=>{let t=n.iconPos(),e=n.buttonProps(),i=n.label();return["p-button-icon",{[`p-button-icon-${t||e?.iconPos}`]:i||e?.label,"p-button-icon-left":(t==="left"||e?.iconPos==="left")&&i||e?.label,"p-button-icon-right":(t==="right"||e?.iconPos==="right")&&i||e?.label,"p-button-icon-top":(t==="top"||e?.iconPos==="top")&&i||e?.label,"p-button-icon-bottom":(t==="bottom"||e?.iconPos==="bottom")&&i||e?.label}]},spinnerIcon:({instance:n})=>Object.entries(n.cx("icon")).filter(([,t])=>!!t).reduce((t,[e])=>t+` ${e}`,"p-button-loading-icon"),label:"p-button-label"},Oi=class We extends ne{name="button";style=Vi;classes=Wo;static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(We)))(o||We)}})();static \u0275prov=W({token:We,factory:We.\u0275fac})};var Pi=new L("BUTTON_INSTANCE"),Qt=class Ae extends Z{componentName="Button";hostName=f("");$pcButton=_(Pi,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=_(j,{self:!0});_componentStyle=_(Oi);type=f("button");badge=f();disabled=f(!1,{transform:F});raised=f(!1,{transform:F});rounded=f(!1,{transform:F});text=f(!1,{transform:F});plain=f(!1,{transform:F});outlined=f(!1,{transform:F});link=f(!1,{transform:F});tabindex=f(0,{transform:vn});size=f();variant=f();style=f();styleClass=f();badgeSeverity=f("secondary");ariaLabel=f();autofocus=f(!1,{transform:F});iconPos=f("left");icon=f();label=f();loading=f(!1,{transform:F});loadingIcon=f();severity=f();buttonProps=f();fluid=f(void 0,{transform:F});iconOnly=f(!1,{transform:F});onClick=nt();onFocus=nt();onBlur=nt();contentTemplate=it("content",{descendants:!1});loadingIconTemplate=it("loadingicon",{descendants:!1});iconTemplate=it("icon",{descendants:!1});pcFluid=_(Dt,{optional:!0,host:!0,skipSelf:!0});hasFluid=y(()=>this.fluid()??!!this.pcFluid);$type=y(()=>this.type()||this.buttonProps()?.type);$ariaLabel=y(()=>this.ariaLabel()||this.buttonProps()?.ariaLabel);mergedStyle=y(()=>this.style()||this.buttonProps()?.style);$disabled=y(()=>this.disabled()||this.loading()||this.buttonProps()?.disabled);$severity=y(()=>this.severity()||this.buttonProps()?.severity);$tabindex=y(()=>this.tabindex()||this.buttonProps()?.tabindex);$autofocus=y(()=>this.autofocus()||this.buttonProps()?.autofocus);$loading=y(()=>this.loading()||this.buttonProps()?.loading);$icon=y(()=>this.icon()||this.buttonProps()?.icon);$label=y(()=>this.label()||this.buttonProps()?.label);$badge=y(()=>this.badge()||this.buttonProps()?.badge);$loadingIcon=y(()=>this.loadingIcon()||this.buttonProps()?.loadingIcon);$badgeSeverity=y(()=>this.badgeSeverity()||this.buttonProps()?.badgeSeverity);showLabel=y(()=>!this.contentTemplate()&&this.$label());showBadge=y(()=>!this.contentTemplate()&&this.$badge());hasIcon=y(()=>this.$icon()||this.iconTemplate()||this.loadingIcon()||this.loadingIconTemplate());$outlined=y(()=>this.outlined()||this.variant()==="outlined"||this.buttonProps()?.outlined||this.buttonProps()?.variant==="outlined");$text=y(()=>this.text()||this.variant()==="text"||this.buttonProps()?.text||this.buttonProps()?.variant==="text");$iconOnly=y(()=>this.iconOnly()||this.hasIcon()&&!this.$label()&&!this.$badge());dataP=y(()=>this.cn({[this.size()]:this.size(),"icon-only":this.$iconOnly(),loading:this.$loading(),fluid:this.hasFluid(),rounded:this.rounded(),raised:this.raised(),outlined:this.$outlined(),text:this.$text(),link:this.link(),vertical:(this.iconPos()==="top"||this.iconPos()==="bottom")&&this.$label()}));dataIconP=y(()=>this.cn({[this.iconPos()]:this.iconPos(),[this.size()]:this.size()}));dataLabelP=y(()=>this.cn({[this.size()]:this.size(),"icon-only":this.$iconOnly()}));onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptm("host"))}getLoadingIconTemplateContext(){return{class:this.cx("loadingIcon"),pt:this.ptm("loadingIcon")}}getIconTemplateContext(){let e=this.cx("icon");return{class:e&&this.cn(e,this.$icon()),pt:this.ptm("icon")}}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(Ae)))(o||Ae)}})();static \u0275cmp=(function(){let e=["content"],i=["loadingicon"],o=["icon"],r=["*"];function g(v,T){v&1&&Je(0)}function x(v,T){if(v&1&&Q(0,"span",5),v&2){let l=m(3);G(l.cn(l.cx("loadingIcon"),"pi-spin",l.$loadingIcon())),N("pBind",l.ptm("loadingIcon")),V("aria-hidden",!0)}}function $(v,T){if(v&1&&(ee(),Q(0,"svg",6)),v&2){let l=m(3);G(l.cn(l.cx("loadingIcon"),l.cx("spinnerIcon"))),N("spin",!0)("pBind",l.ptm("loadingIcon")),V("aria-hidden",!0)}}function oe(v,T){if(v&1&&A(0,x,1,4,"span",2)(1,$,1,5,"svg",4),v&2){let l=m(2);E(l.$loadingIcon()?0:1)}}function be(v,T){v&1&&Je(0)}function C(v,T){if(v&1&&Ke(0,be,1,0,"ng-container",7),v&2){let l=m(2);N("ngTemplateOutlet",l.loadingIconTemplate())("ngTemplateOutletContext",l.getLoadingIconTemplateContext())}}function w(v,T){if(v&1&&A(0,oe,2,1)(1,C,1,2,"ng-container"),v&2){let l=m();E(l.loadingIconTemplate()?1:0)}}function u(v,T){if(v&1&&Q(0,"span",5),v&2){let l=m(2);G(l.cn(l.cx("icon"),l.$icon())),N("pBind",l.ptm("icon")),V("data-p",l.dataIconP())}}function Ee(v,T){v&1&&Je(0)}function Nt(v,T){if(v&1&&Ke(0,Ee,1,0,"ng-container",7),v&2){let l=m(2);N("ngTemplateOutlet",l.iconTemplate())("ngTemplateOutletContext",l.getIconTemplateContext())}}function Ze(v,T){if(v&1&&(A(0,u,1,4,"span",2),A(1,Nt,1,2,"ng-container")),v&2){let l=m();E(l.$icon()&&!l.iconTemplate()?0:-1),a(),E(!l.icon()&&l.iconTemplate()?1:-1)}}function Wi(v,T){if(v&1&&(s(0,"span",5),p(1),d()),v&2){let l=m();G(l.cx("label")),N("pBind",l.ptm("label")),V("aria-hidden",l.$icon()&&!l.$label())("data-p",l.dataLabelP()),a(),b(l.$label())}}function Xi(v,T){if(v&1&&Q(0,"p-badge",3),v&2){let l=m();N("value",l.$badge())("severity",l.$badgeSeverity())("pt",l.ptm("pcBadge"))("unstyled",l.unstyled())}}return te({type:Ae,selectors:[["p-button"]],contentQueries:function(T,l,ye){T&1&&pn(ye,l.contentTemplate,e,4)(ye,l.loadingIconTemplate,i,4)(ye,l.iconTemplate,o,4),T&2&&gn(3)},inputs:{hostName:[1,"hostName"],type:[1,"type"],badge:[1,"badge"],disabled:[1,"disabled"],raised:[1,"raised"],rounded:[1,"rounded"],text:[1,"text"],plain:[1,"plain"],outlined:[1,"outlined"],link:[1,"link"],tabindex:[1,"tabindex"],size:[1,"size"],variant:[1,"variant"],style:[1,"style"],styleClass:[1,"styleClass"],badgeSeverity:[1,"badgeSeverity"],ariaLabel:[1,"ariaLabel"],autofocus:[1,"autofocus"],iconPos:[1,"iconPos"],icon:[1,"icon"],label:[1,"label"],loading:[1,"loading"],loadingIcon:[1,"loadingIcon"],severity:[1,"severity"],buttonProps:[1,"buttonProps"],fluid:[1,"fluid"],iconOnly:[1,"iconOnly"]},outputs:{onClick:"onClick",onFocus:"onFocus",onBlur:"onBlur"},features:[O([Oi,{provide:Pi,useExisting:Ae},{provide:ue,useExisting:Ae}]),le([j]),D],ngContentSelectors:r,decls:7,vars:18,consts:[["pRipple","",3,"click","focus","blur","disabled","pAutoFocus","pBind"],[4,"ngTemplateOutlet"],[3,"class","pBind"],[3,"value","severity","pt","unstyled"],["data-p-icon","spinner",3,"class","spin","pBind"],[3,"pBind"],["data-p-icon","spinner",3,"spin","pBind"],[4,"ngTemplateOutlet","ngTemplateOutletContext"]],template:function(T,l){T&1&&(et(),s(0,"button",0),k("click",function(Fe){return l.onClick.emit(Fe)})("focus",function(Fe){return l.onFocus.emit(Fe)})("blur",function(Fe){return l.onBlur.emit(Fe)}),tt(1),Ke(2,g,1,0,"ng-container",1),A(3,w,2,1),A(4,Ze,2,2),A(5,Wi,2,6,"span",2),A(6,Xi,1,4,"p-badge",3),d()),T&2&&(fn(l.mergedStyle()),G(l.cn(l.cx("root"),l.styleClass(),l.buttonProps()?.styleClass)),N("disabled",l.$disabled())("pAutoFocus",l.$autofocus())("pBind",l.ptm("root")),V("type",l.$type())("aria-label",l.$ariaLabel())("tabindex",l.$tabindex())("data-p",l.dataP())("data-p-disabled",l.$disabled())("data-p-severity",l.$severity()),a(2),N("ngTemplateOutlet",l.contentTemplate()),a(),E(l.$loading()?3:-1),a(),E(l.$loading()?-1:4),a(),E(l.showLabel()?5:-1),a(),E(l.showBadge()?6:-1))},dependencies:[_n,Ni,Fi,Ei,Bi,Yt,j],encapsulation:2})})()};var Ri=class Zt{static \u0275fac=function(i){return new(i||Zt)};static \u0275mod=Y({type:Zt});static \u0275inj=X({imports:[Qt]})};var ji=class Mt extends Z{modelValue=B(void 0);$filled=y(()=>at(this.modelValue()));writeModelValue(e){this.modelValue.set(e)}static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(Mt)))(o||Mt)}})();static \u0275dir=I({type:Mt,features:[D]})};var $i=`
    .p-inputtext {
        font-weight: dt('inputtext.font.weight');
        font-size: dt('inputtext.font.size');
        color: dt('inputtext.color');
        background: dt('inputtext.background');
        padding-block: dt('inputtext.padding.y');
        padding-inline: dt('inputtext.padding.x');
        border: 1px solid dt('inputtext.border.color');
        transition:
            background dt('inputtext.transition.duration'),
            color dt('inputtext.transition.duration'),
            border-color dt('inputtext.transition.duration'),
            outline-color dt('inputtext.transition.duration'),
            box-shadow dt('inputtext.transition.duration');
        appearance: none;
        border-radius: dt('inputtext.border.radius');
        outline-color: transparent;
        box-shadow: dt('inputtext.shadow');
    }

    .p-inputtext:enabled:hover {
        border-color: dt('inputtext.hover.border.color');
    }

    .p-inputtext:enabled:focus {
        border-color: dt('inputtext.focus.border.color');
        box-shadow: dt('inputtext.focus.ring.shadow');
        outline: dt('inputtext.focus.ring.width') dt('inputtext.focus.ring.style') dt('inputtext.focus.ring.color');
        outline-offset: dt('inputtext.focus.ring.offset');
    }

    .p-inputtext.p-invalid {
        border-color: dt('inputtext.invalid.border.color');
    }

    .p-inputtext.p-variant-filled {
        background: dt('inputtext.filled.background');
    }

    .p-inputtext.p-variant-filled:enabled:hover {
        background: dt('inputtext.filled.hover.background');
    }

    .p-inputtext.p-variant-filled:enabled:focus {
        background: dt('inputtext.filled.focus.background');
    }

    .p-inputtext:disabled {
        opacity: 1;
        background: dt('inputtext.disabled.background');
        color: dt('inputtext.disabled.color');
    }

    .p-inputtext::placeholder {
        color: dt('inputtext.placeholder.color');
    }

    .p-inputtext.p-invalid::placeholder {
        color: dt('inputtext.invalid.placeholder.color');
    }

    .p-inputtext-sm {
        font-size: dt('inputtext.sm.font.size');
        padding-block: dt('inputtext.sm.padding.y');
        padding-inline: dt('inputtext.sm.padding.x');
    }

    .p-inputtext-lg {
        font-size: dt('inputtext.lg.font.size');
        padding-block: dt('inputtext.lg.padding.y');
        padding-inline: dt('inputtext.lg.padding.x');
    }

    .p-inputtext-fluid {
        width: 100%;
    }
`;var Yo={root:({instance:n})=>["p-inputtext p-component",{"p-filled":n.$filled(),"p-inputtext-sm":n.pSize()==="small","p-inputtext-lg":n.pSize()==="large","p-invalid":n.invalid(),"p-variant-filled":n.$variant()==="filled","p-inputtext-fluid":n.hasFluid}]},Li=class Xe extends ne{name="inputtext";style=$i;classes=Yo;static \u0275fac=(()=>{let e;return function(o){return(e||(e=M(Xe)))(o||Xe)}})();static \u0275prov=W({token:Xe,factory:Xe.\u0275fac})};var Gi=new L("INPUTTEXT_INSTANCE"),Ui=class Ye extends ji{componentName="InputText";hostName=f("");pInputTextPT=f();pInputTextUnstyled=f();bindDirectiveInstance=_(j,{self:!0});$pcInputText=_(Gi,{optional:!0,skipSelf:!0})??void 0;ngControl=_(pe,{optional:!0,self:!0});pcFluid=_(Dt,{optional:!0,host:!0,skipSelf:!0});pSize=f();variant=f();fluid=f(void 0,{transform:F});invalid=f(void 0,{transform:F});$variant=y(()=>this.variant()||this.config.inputVariant()||void 0);_componentStyle=_(Li);get hasFluid(){return this.fluid()??!!this.pcFluid}dataP=y(()=>this.cn({invalid:this.invalid(),fluid:this.hasFluid,filled:this.$variant()==="filled",[this.pSize()]:this.pSize()}));constructor(){super(),se(()=>{this.directivePT.set(this.pInputTextPT())}),se(()=>{this.directiveUnstyled.set(this.pInputTextUnstyled())})}onAfterViewInit(){this.writeModelValue(this.ngControl?.value??this.el.nativeElement.value),this.cd.detectChanges()}onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptm("root"))}onDoCheck(){this.writeModelValue(this.ngControl?.value??this.el.nativeElement.value)}onInput(){this.writeModelValue(this.ngControl?.value??this.el.nativeElement.value)}static \u0275fac=function(i){return new(i||Ye)};static \u0275dir=I({type:Ye,selectors:[["","pInputText",""]],hostVars:3,hostBindings:function(i,o){i&1&&k("input",function(){return o.onInput()}),i&2&&(V("data-p",o.dataP()),G(o.cx("root")))},inputs:{hostName:[1,"hostName"],pInputTextPT:[1,"pInputTextPT"],pInputTextUnstyled:[1,"pInputTextUnstyled"],pSize:[1,"pSize"],variant:[1,"variant"],fluid:[1,"fluid"],invalid:[1,"invalid"]},features:[O([Li,{provide:Gi,useExisting:Ye},{provide:ue,useExisting:Ye}]),le([j]),D]})},qi=class Kt{static \u0275fac=function(i){return new(i||Kt)};static \u0275mod=Y({type:Kt});static \u0275inj=X({})};var St=class n{http=_(In);base=`${On.apiBaseUrl}/install`;status(){return this.http.get(`${this.base}/status`)}requirements(t){return this.http.post(`${this.base}/requirements`,{},this.auth(t))}testDatabase(t,e){return this.http.post(`${this.base}/database`,e,this.auth(t))}install(t,e){return this.http.post(this.base,e,this.auth(t))}update(t){return this.http.post(`${this.base}/update`,{},this.auth(t))}auth(t){return{headers:new xn({"X-Install-Token":t}),context:new Dn().set(Pn,!0)}}static \u0275fac=function(e){return new(e||n)};static \u0275prov=W({token:n,factory:n.\u0275fac,providedIn:"root"})};var zi=n=>({version:n}),Qo=n=>({min:n}),Ko=(n,t)=>({from:n,to:t}),Jo=n=>({to:n}),er=(n,t)=>t.key;function tr(n,t){n&1&&(s(0,"p",1),p(1),d()),n&2&&(a(),b(t))}function nr(n,t){n&1&&(s(0,"p"),p(1),c(2,"transloco"),d()),n&2&&(a(),b(h(2,1,"install.loading")))}function ir(n,t){if(n&1&&A(0,tr,2,1,"p",1)(1,nr,3,3,"p"),n&2){let e,i=m();E((e=i.error())?0:1,e)}}function or(n,t){if(n&1&&(p(0),c(1,"transloco")),n&2){m(2);let e=Oe(4);ae(" \xB7 ",xe(1,1,"install.installedVersion",Pe(4,zi,e.installed_version))," ")}}function rr(n,t){if(n&1&&(s(0,"div",3)(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d()()),n&2){m(2);let e=Oe(4);a(2),b(h(3,2,"install.tokenMissing.title")),a(3),ae(" ",xe(6,4,"install.tokenMissing.body",Pe(7,Qo,e.token_min_length))," ")}}function ar(n,t){n&1&&(s(0,"div",3)(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d()()),n&2&&(a(2),b(h(3,2,"install.locked.title")),a(3),b(h(6,4,"install.locked.body")))}function sr(n,t){n&1&&(s(0,"div",8)(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d()()),n&2&&(a(2),b(h(3,2,"install.update.done")),a(3),b(xe(6,4,"install.update.doneBody",Pe(7,Jo,t.to))))}function lr(n,t){if(n&1){let e=Ce();s(0,"form",4),k("ngSubmit",function(){K(e);let o=m(2);return J(o.update())}),s(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d(),s(7,"label",5),p(8),c(9,"transloco"),d(),s(10,"input",6),q(),d(),Q(11,"p-button",7),c(12,"transloco"),d(),A(13,sr,7,9,"div",8)}if(n&2){let e,i=m(2),o=Oe(4);fe("hidden",i.updated()),N("formGroup",i.tokenForm),a(2),b(h(3,10,"install.update.title")),a(3),ae(" ",xe(6,12,"install.update.body",yn(19,Ko,o.installed_version,o.version))," "),a(3),b(h(9,15,"install.token.label")),a(2),H(),a(),N("label",h(12,17,"install.update.run"))("loading",i.busy())("disabled",i.tokenForm.invalid),a(2),E((e=i.updated())?13:-1,e)}}function dr(n,t){if(n&1&&(s(0,"li"),p(1),c(2,"transloco"),d()),n&2){let e=t.$implicit,i=m(4);fe("active",i.step()===e),V("aria-current",i.step()===e?"step":null),a(),ae(" ",h(2,4,"install.steps."+e)," ")}}function ur(n,t){if(n&1&&(s(0,"ol",9),c(1,"transloco"),Te(2,dr,3,6,"li",12,cn),d()),n&2){let e=m(3);V("aria-label",h(1,1,"install.steps.label")),a(2),Be(e.stepOrder)}}function cr(n,t){if(n&1){let e=Ce();s(0,"form",4),k("ngSubmit",function(){K(e);let o=m(3);return J(o.checkToken())}),s(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d(),s(7,"label",5),p(8),c(9,"transloco"),d(),s(10,"input",13),q(),d(),Q(11,"p-button",7),c(12,"transloco"),d()}if(n&2){let e=m(3);N("formGroup",e.tokenForm),a(2),b(h(3,7,"install.token.title")),a(3),b(h(6,9,"install.token.help")),a(3),b(h(9,11,"install.token.label")),a(2),H(),a(),N("label",h(12,13,"install.continue"))("loading",e.busy())("disabled",e.tokenForm.invalid)}}function pr(n,t){if(n&1&&(s(0,"li"),Q(1,"i",20),s(2,"span",21),p(3),c(4,"transloco"),d(),p(5),s(6,"small"),p(7),d()()),n&2){let e=t.$implicit;fe("fail",!e.ok),a(),G(e.ok?"pi pi-check-circle":"pi pi-times-circle"),a(2),ae(" ",h(4,7,e.ok?"install.requirements.ok":"install.requirements.failed")," "),a(2),ae(" ",e.label," "),a(2),ae("(",e.detail,")")}}function gr(n,t){n&1&&(s(0,"p",16),p(1),c(2,"transloco"),d()),n&2&&(a(),b(h(2,1,"install.requirements.mustFix")))}function hr(n,t){if(n&1){let e=Ce();s(0,"ul",14),Te(1,pr,8,9,"li",15,er),d(),A(3,gr,3,3,"p",16),s(4,"div",17)(5,"p-button",18),c(6,"transloco"),k("onClick",function(){K(e);let o=m(4);return J(o.recheckRequirements())}),d(),s(7,"p-button",19),c(8,"transloco"),k("onClick",function(){K(e);let o=m(4);return J(o.goTo("database"))}),d()()}if(n&2){let e=t,i=m(4);a(),Be(e.checks),a(2),E(e.passes?-1:3),a(2),N("label",h(6,5,"install.requirements.recheck"))("loading",i.busy()),a(2),N("label",h(8,7,"install.continue"))("disabled",!e.passes)}}function fr(n,t){if(n&1&&(s(0,"div",11)(1,"h2"),p(2),c(3,"transloco"),d(),A(4,hr,9,9),d()),n&2){let e,i=m(3);a(2),b(h(3,2,"install.requirements.title")),a(2),E((e=i.requirements())?4:-1,e)}}function mr(n,t){n&1&&(s(0,"p",32),p(1),c(2,"transloco"),d()),n&2&&(a(),b(h(2,1,"install.database.ok")))}function br(n,t){if(n&1){let e=Ce();s(0,"form",4),k("ngSubmit",function(){K(e);let o=m(3);return J(o.testDatabase())}),s(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d(),s(7,"label",22),p(8),c(9,"transloco"),d(),s(10,"input",23),q(),d(),s(11,"label",24),p(12),c(13,"transloco"),d(),s(14,"input",25),q(),d(),s(15,"label",26),p(16),c(17,"transloco"),d(),s(18,"input",27),q(),d(),s(19,"label",28),p(20),c(21,"transloco"),d(),s(22,"input",29),q(),d(),s(23,"label",30),p(24),c(25,"transloco"),d(),s(26,"input",31),q(),d(),A(27,mr,3,3,"p",32),s(28,"div",17)(29,"p-button",33),c(30,"transloco"),k("onClick",function(){K(e);let o=m(3);return J(o.goTo("requirements"))}),d(),Q(31,"p-button",34),c(32,"transloco"),s(33,"p-button",19),c(34,"transloco"),k("onClick",function(){K(e);let o=m(3);return J(o.goTo("admin"))}),d()()()}if(n&2){let e=m(3);N("formGroup",e.databaseForm),a(2),b(h(3,14,"install.database.title")),a(3),b(h(6,16,"install.database.help")),a(3),b(h(9,18,"install.database.host")),a(2),H(),a(2),b(h(13,20,"install.database.port")),a(2),H(),a(2),b(h(17,22,"install.database.name")),a(2),H(),a(2),b(h(21,24,"install.database.username")),a(2),H(),a(2),b(h(25,26,"install.database.password")),a(2),H(),a(),E(e.databaseOk()?27:-1),a(2),N("label",h(30,28,"install.back")),a(2),N("label",h(32,30,"install.database.test"))("loading",e.busy()),a(2),N("label",h(34,32,"install.continue"))("disabled",!e.databaseOk())}}function yr(n,t){if(n&1){let e=Ce();s(0,"form",4),k("ngSubmit",function(){K(e);let o=m(3);return J(o.install())}),s(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"label",35),p(5),c(6,"transloco"),d(),s(7,"input",36),q(),d(),s(8,"label",37),p(9),c(10,"transloco"),d(),s(11,"select",38),q(),s(12,"option",39),p(13),c(14,"transloco"),d(),s(15,"option",40),p(16),c(17,"transloco"),d()(),s(18,"label",41),p(19),c(20,"transloco"),d(),s(21,"input",42),q(),d(),s(22,"label",43),p(23),c(24,"transloco"),d(),s(25,"input",44),q(),d(),s(26,"label",45),p(27),c(28,"transloco"),d(),s(29,"input",46),q(),d(),s(30,"small"),p(31),c(32,"transloco"),d(),s(33,"div",17)(34,"p-button",33),c(35,"transloco"),k("onClick",function(){K(e);let o=m(3);return J(o.goTo("database"))}),d(),Q(36,"p-button",7),c(37,"transloco"),d()()}if(n&2){let e=m(3);N("formGroup",e.adminForm),a(2),b(h(3,14,"install.admin.title")),a(3),b(h(6,16,"install.admin.appUrl")),a(2),H(),a(2),b(h(10,18,"install.admin.locale")),a(2),H(),a(2),b(h(14,20,"layout.language.en")),a(3),b(h(17,22,"layout.language.es")),a(3),b(h(20,24,"install.admin.name")),a(2),H(),a(2),b(h(24,26,"install.admin.email")),a(2),H(),a(2),b(h(28,28,"install.admin.password")),a(2),H(),a(2),b(h(32,30,"install.admin.passwordHelp")),a(3),N("label",h(35,32,"install.back")),a(2),N("label",h(37,34,"install.admin.install"))("loading",e.busy())("disabled",e.adminForm.invalid)}}function vr(n,t){n&1&&(s(0,"div",8)(1,"h2"),p(2),c(3,"transloco"),d(),s(4,"p"),p(5),c(6,"transloco"),d(),s(7,"a",47),p(8),c(9,"transloco"),d()()),n&2&&(a(2),b(h(3,3,"install.done.title")),a(3),b(h(6,5,"install.done.body")),a(3),b(h(9,7,"install.done.open")))}function _r(n,t){if(n&1&&(A(0,ur,4,3,"ol",9),A(1,cr,13,15,"form",10)(2,fr,5,4,"div",11)(3,br,35,34,"form",10)(4,yr,38,36,"form",10)(5,vr,10,9,"div",8)),n&2){let e,i=m(2);E(i.step()!=="done"?0:-1),a(),E((e=i.step())==="token"?1:e==="requirements"?2:e==="database"?3:e==="admin"?4:e==="done"?5:-1)}}function Cr(n,t){n&1&&(s(0,"p",1),p(1),d()),n&2&&(a(),b(t))}function xr(n,t){if(n&1&&(s(0,"p",2),p(1),c(2,"transloco"),A(3,or,2,6),d(),A(4,rr,7,9,"div",3)(5,ar,7,6,"div",3)(6,lr,14,22)(7,_r,6,2),A(8,Cr,2,1,"p",1)),n&2){let e,i,o=m(),r=Oe(4);a(),ae(" ",xe(2,4,"install.version",Pe(7,zi,r.version))," "),a(2),E(r.installed_version?3:-1),a(),E((e=r.state)==="token_missing"?4:e==="locked"?5:e==="ready_to_update"?6:e==="ready_to_install"?7:-1),a(4),E((i=o.error())?8:-1,i)}}var Hi=class n{api=_(St);destroyRef=_(ke);transloco=_(Sn);fb=_(Ci).nonNullable;status=B(null);step=B("token");busy=B(!1);error=B(null);requirements=B(null);databaseOk=B(!1);updated=B(null);stepOrder=["token","requirements","database","admin"];tokenForm=this.fb.group({token:["",P.required]});databaseForm=this.fb.group({host:["127.0.0.1",P.required],port:[3306,[P.required,P.min(1),P.max(65535)]],database:["",P.required],username:["",P.required],password:[""]});adminForm=this.fb.group({app_url:[this.defaultUrl(),[P.required,P.pattern(/^https?:\/\/.+/)]],locale:this.fb.control("en"),name:["",P.required],email:["",[P.required,P.email]],password:["",[P.required,P.minLength(10)]]});ngOnInit(){this.databaseForm.valueChanges.pipe(Mn(this.destroyRef)).subscribe(()=>this.databaseOk.set(!1)),this.api.status().subscribe({next:t=>this.status.set(t),error:t=>this.fail(t)})}checkToken(){this.tokenForm.invalid||this.run(this.api.requirements(this.tokenForm.controls.token.value),t=>{this.requirements.set(t),this.step.set("requirements")})}recheckRequirements(){this.run(this.api.requirements(this.tokenForm.controls.token.value),t=>this.requirements.set(t))}goTo(t){this.error.set(null),this.step.set(t)}testDatabase(){if(this.databaseForm.invalid){this.databaseForm.markAllAsTouched();return}this.run(this.api.testDatabase(this.tokenForm.controls.token.value,this.databaseForm.getRawValue()),()=>this.databaseOk.set(!0))}install(){if(this.adminForm.invalid){this.adminForm.markAllAsTouched();return}let{app_url:t,locale:e,name:i,email:o,password:r}=this.adminForm.getRawValue();this.run(this.api.install(this.tokenForm.controls.token.value,{database:this.databaseForm.getRawValue(),app_url:t,locale:e,admin:{name:i,email:o,password:r}}),()=>this.step.set("done"))}update(){this.tokenForm.invalid||this.run(this.api.update(this.tokenForm.controls.token.value),t=>this.updated.set(t))}defaultUrl(){return document.baseURI.replace(/\/+$/,"")}run(t,e){this.busy.set(!0),this.error.set(null),t.subscribe({next:i=>{this.busy.set(!1),e(i)},error:i=>{this.busy.set(!1),this.fail(i)}})}fail(t){let e=t.error;this.error.set(e?.message??this.transloco.translate("install.errors.generic"))}static \u0275fac=function(e){return new(e||n)};static \u0275cmp=te({type:n,selectors:[["app-install-page"]],decls:7,vars:5,consts:[[1,"install"],["role","alert",1,"error"],[1,"versions"],["role","status",1,"notice"],[1,"card",3,"ngSubmit","formGroup"],["for","token"],["id","token","type","password","pInputText","","formControlName","token"],["type","submit",3,"label","loading","disabled"],["role","status",1,"notice","success"],[1,"steps"],[1,"card",3,"formGroup"],[1,"card"],[3,"active"],["id","token","type","password","autocomplete","off","pInputText","","formControlName","token"],[1,"checks"],[3,"fail"],[1,"error"],[1,"actions"],["severity","secondary",3,"onClick","label","loading"],[3,"onClick","label","disabled"],["aria-hidden","true"],[1,"sr-only"],["for","db-host"],["id","db-host","pInputText","","formControlName","host"],["for","db-port"],["id","db-port","type","number","pInputText","","formControlName","port"],["for","db-name"],["id","db-name","pInputText","","formControlName","database"],["for","db-user"],["id","db-user","pInputText","","formControlName","username","autocomplete","off"],["for","db-pass"],["id","db-pass","type","password","pInputText","","formControlName","password","autocomplete","off"],["role","status",1,"success"],["severity","secondary",3,"onClick","label"],["type","submit","severity","secondary",3,"label","loading"],["for","app-url"],["id","app-url","type","url","pInputText","","formControlName","app_url"],["for","locale"],["id","locale","formControlName","locale"],["value","en"],["value","es"],["for","admin-name"],["id","admin-name","pInputText","","formControlName","name"],["for","admin-email"],["id","admin-email","type","email","pInputText","","formControlName","email"],["for","admin-pass"],["id","admin-pass","type","password","pInputText","","formControlName","password","autocomplete","new-password"],["href","./"]],template:function(e,i){if(e&1&&(s(0,"section",0)(1,"h1"),p(2),c(3,"transloco"),d(),mn(4),A(5,ir,2,1)(6,xr,9,9),d()),e&2){a(2),b(h(3,2,"install.title")),a(2);let o=bn(i.status());a(),E(o===null?5:6)}},dependencies:[xi,fi,yi,_i,vt,Ut,xt,gi,hi,Gt,qt,Ri,Qt,qi,Ui,Nn],styles:[".install[_ngcontent-%COMP%]{max-width:40rem;margin:0 auto}.versions[_ngcontent-%COMP%]{color:var(--%NS%p-text-muted-color)}.steps[_ngcontent-%COMP%]{display:flex;flex-wrap:wrap;gap:.5rem;padding:0;margin:1rem 0;list-style:none}.steps[_ngcontent-%COMP%]   li[_ngcontent-%COMP%]{padding:.25rem .75rem;border-radius:1rem;background:var(--%NS%p-surface-100);color:var(--%NS%p-text-muted-color)}.steps[_ngcontent-%COMP%]   li.active[_ngcontent-%COMP%]{background:var(--%NS%p-primary-color);color:var(--%NS%p-primary-contrast-color)}.card[_ngcontent-%COMP%], .notice[_ngcontent-%COMP%]{display:flex;flex-direction:column;gap:.5rem;padding:1rem;border:1px solid var(--%NS%p-content-border-color);border-radius:var(--%NS%p-content-border-radius)}.hidden[_ngcontent-%COMP%]{display:none}.actions[_ngcontent-%COMP%]{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.5rem}.checks[_ngcontent-%COMP%]{padding:0;list-style:none}.checks[_ngcontent-%COMP%]   li[_ngcontent-%COMP%]{display:flex;align-items:center;gap:.5rem;padding:.125rem 0;color:var(--%NS%p-green-700)}.checks[_ngcontent-%COMP%]   li.fail[_ngcontent-%COMP%], .error[_ngcontent-%COMP%]{color:var(--%NS%p-red-600)}.success[_ngcontent-%COMP%]{color:var(--%NS%p-green-700)}select[_ngcontent-%COMP%]{padding:.5rem}.sr-only[_ngcontent-%COMP%]{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}"]})};export{Hi as InstallPage};
