import{t as R}from"./chunk-DPb5cmPl.js";import{o as M}from"./chunk-Rhtva7tY.js";import{$ as Ms,Bn as yg,Bt as dg,D as y,F as Aw,Fn as w,In as wg,Ot as _C,Pn as vu,Qt as hj,Rn as wo,U as Hi,Vn as yn,Wn as zn,bt as XC,c as hi,f as wa,nn as kb,ot as R$1,qt as g,s as ha,u as qe,zn as xs}from"./main-HFHLBCV6.js";var P=class x extends ha{modelValue=yn(void 0);$filled=xs(()=>y(this.modelValue()));writeModelValue(e){this.modelValue.set(e)}static ɵfac=(()=>{let e;return function(o){return(e||(e=vu(x)))(o||x)}})();static ɵdir=Ms({type:x,features:[dg]})};var z=`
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
`;var $={root:({instance:t})=>[`p-inputtext p-component`,{"p-filled":t.$filled(),"p-inputtext-sm":t.pSize()===`small`,"p-inputtext-lg":t.pSize()===`large`,"p-invalid":t.invalid(),"p-variant-filled":t.$variant()===`filled`,"p-inputtext-fluid":t.hasFluid}]};var H=class a extends qe{name=`inputtext`;style=z;classes=$;static ɵfac=(()=>{let e;return function(o){return(e||(e=vu(a)))(o||a)}})();static ɵprov=R$1({token:a,factory:a.ɵfac})};var V=new w(`INPUTTEXT_INSTANCE`);var rt=class u extends P{componentName=`InputText`;hostName=hj(``);pInputTextPT=hj();pInputTextUnstyled=hj();bindDirectiveInstance=g(wa,{self:!0});$pcInputText=g(V,{optional:!0,skipSelf:!0})??void 0;ngControl=g(M,{optional:!0,self:!0});pcFluid=g(R,{optional:!0,host:!0,skipSelf:!0});pSize=hj();variant=hj();fluid=hj(void 0,{transform:kb});invalid=hj(void 0,{transform:kb});$variant=xs(()=>this.variant()||this.config.inputVariant()||void 0);_componentStyle=g(H);get hasFluid(){return this.fluid()??!!this.pcFluid}dataP=xs(()=>this.cn({invalid:this.invalid(),fluid:this.hasFluid,filled:this.$variant()===`filled`,[this.pSize()]:this.pSize()}));constructor(){super(),Hi(()=>{this.directivePT.set(this.pInputTextPT())}),Hi(()=>{this.directiveUnstyled.set(this.pInputTextUnstyled())})}onAfterViewInit(){this.writeModelValue(this.ngControl?.value??this.el.nativeElement.value),this.cd.detectChanges()}onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptm(`root`))}onDoCheck(){this.writeModelValue(this.ngControl?.value??this.el.nativeElement.value)}onInput(){this.writeModelValue(this.ngControl?.value??this.el.nativeElement.value)}static ɵfac=function(n){return new(n||u)};static ɵdir=Ms({type:u,selectors:[[``,`pInputText`,``]],hostVars:3,hostBindings:function(n,o){n&1&&wg(`input`,function(){return o.onInput()}),n&2&&(yg(`data-p`,o.dataP()),_C(o.cx(`root`)))},inputs:{hostName:[1,`hostName`],pInputTextPT:[1,`pInputTextPT`],pInputTextUnstyled:[1,`pInputTextUnstyled`],pSize:[1,`pSize`],variant:[1,`variant`],fluid:[1,`fluid`],invalid:[1,`invalid`]},features:[XC([H,{provide:V,useExisting:u},{provide:hi,useExisting:u}]),Aw([wa]),dg]})};var at=class v{static ɵfac=function(n){return new(n||v)};static ɵmod=wo({type:v});static ɵinj=zn({})};export{rt as n,at as t};