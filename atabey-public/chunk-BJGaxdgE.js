import{A as L0,B as PA,Bt as rW,C as I5,Ct as fc,Dt as i0,F as Nv,G as SD,Gt as us,Ht as tM,It as pc,J as Sv,K as SW,L as OW,Lt as pf,M as Mt,N as Mv,Ot as jH,P as N5,Pt as p3,Qt as wM,S as I0,T as Iv,Ut as tc,W as S5,X as T0,Xt as w0,Y as T,Z as T5,Zt as wD,_ as F5,at as Vo,b as Fr,bt as eM,ct as Wv,d as D,en as wf,et as Tg,f as D0,ft as Yi,g as Ev,h as Ef,it as VW,k as Kt$1,kt as le,l as C5,ln as yn$1,mt as _f,nt as Tv,o as $0,on as xv,p as D5,q as St$1,rn as wv,s as C,sn as yI,u as Cc,un as yv,v as FH,vt as c_,w as If,wt as gt,y as Fe,z as Ot,zt as pt}from"./main-2RMJUIHC.js";var gn={root:`p-fluid`};var Qt=class J extends Vo{name=`fluid`;classes=gn;static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(J)))(i||J)}})();static ɵprov=T({token:J,factory:J.ɵfac})};var Wt=new C(`FLUID_INSTANCE`);var Yt=class j extends SW{componentName=`Fluid`;$pcFluid=D(Wt,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=D(OW,{self:!0});_componentStyle=D(Qt);onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptms([`host`,`root`]))}static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(j)))(i||j)}})();static ɵcmp=(function(){return pf({type:j,selectors:[[`p-fluid`]],hostVars:2,hostBindings:function(i,S){i&2&&Yi(S.cx(`root`))},features:[_f([Qt,{provide:Wt,useExisting:j},{provide:PA,useExisting:j}]),i0([OW]),yv],ngContentSelectors:[`*`],decls:1,vars:0,template:function(i,S){i&1&&(Mv(),Nv(0))},dependencies:[Cc],encapsulation:2})})()};var fn=`
    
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
`;var vn={root:`p-ink`};var Jt=class nt extends Vo{name=`ripple`;style=fn;classes=vn;static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(nt)))(i||nt)}})();static ɵprov=T({token:nt,factory:nt.ɵfac})};var Kt=class kt extends SW{componentName=`Ripple`;_componentStyle=D(Jt);animationListener;mouseDownListener;timeout;constructor(){super(),Mt(()=>{p3(this.platformId)&&(this.config.ripple()?yn$1(()=>{this.getInk()||(this.create(),this.mouseDownListener=this.renderer.listen(this.el.nativeElement,`mousedown`,this.onMouseDown.bind(this)))}):this.remove())})}onMouseDown(t){let n=this.getInk();if(!n||this.document.defaultView?.getComputedStyle(n,null).display===`none`)return;if(this.$unstyled()||SD(n,this.pcn(`p-ink-active`)),n.setAttribute(`data-p-ink-active`,`false`),!S5(n)&&!T5(n)){let h=Math.max(D5(this.el.nativeElement),I5(this.el.nativeElement));n.style.height=h+`px`,n.style.width=h+`px`}let i=C5(this.el.nativeElement),S=t.pageX-i.left+this.document.body.scrollTop-T5(n)/2,N=t.pageY-i.top+this.document.body.scrollLeft-S5(n)/2;this.renderer.setStyle(n,`top`,N+`px`),this.renderer.setStyle(n,`left`,S+`px`),this.$unstyled()||wD(n,this.pcn(`p-ink-active`)),n.setAttribute(`data-p-ink-active`,`true`),this.timeout=setTimeout(()=>{let h=this.getInk();h&&(this.$unstyled()||SD(h,this.pcn(`p-ink-active`)),h.setAttribute(`data-p-ink-active`,`false`))},401)}getInk(){let t=this.el.nativeElement.children;for(let n=0;n<t.length;n++)if(t[n].getAttribute(`data-p-ink`)===`true`)return t[n];return null}resetInk(){let t=this.getInk();t&&(this.$unstyled()||SD(t,this.pcn(`p-ink-active`)),t.setAttribute(`data-p-ink-active`,`false`))}onAnimationEnd(t){this.timeout&&clearTimeout(this.timeout),this.$unstyled()||SD(t.currentTarget,this.pcn(`p-ink-active`)),t.currentTarget.setAttribute(`data-p-ink-active`,`false`)}create(){let t=this.renderer.createElement(`span`);this.renderer.addClass(t,this.pcn(`p-ink`)),this.renderer.appendChild(this.el.nativeElement,t),this.renderer.setAttribute(t,`data-p-ink`,`true`),this.renderer.setAttribute(t,`data-p-ink-active`,`false`),this.renderer.setAttribute(t,`aria-hidden`,`true`),this.renderer.setAttribute(t,`role`,`presentation`),this.animationListener||(this.animationListener=this.renderer.listen(t,`animationend`,this.onAnimationEnd.bind(this)))}remove(){let t=this.getInk();t&&(this.mouseDownListener&&this.mouseDownListener(),this.animationListener&&this.animationListener(),this.mouseDownListener=null,this.animationListener=null,N5(t))}onDestroy(){this.config&&this.config.ripple()&&this.remove()}static ɵfac=function(n){return new(n||kt)};static ɵdir=Ot({type:kt,selectors:[[``,`pRipple`,``]],hostVars:2,hostBindings:function(n,i){n&2&&Yi(i.pcn(`p-ripple`))},features:[_f([Jt]),yv]})};var tn=`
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
`;var nn={name:`spinner`,meta:{tags:[`spinner`,`loading`,`process`,`wait`,`buffering`]},svg:{xmlns:`http://www.w3.org/2000/svg`,width:20,height:20,viewBox:`0 0 20 20`,fill:`none`},nodes:[[`path`,{d:`M1 10C1 5.02579 5.02579 1 10 1C12.3905 1 14.562 1.9393 16.1738 3.45312C16.4756 3.73669 16.4905 4.21178 16.207 4.51367C15.9235 4.81558 15.4484 4.83039 15.1465 4.54688C13.7983 3.2807 11.9895 2.5 10 2.5C5.85421 2.5 2.5 5.85421 2.5 10C2.5 14.1458 5.85421 17.5 10 17.5C14.1458 17.5 17.5 14.1458 17.5 10C17.5 9.58579 17.8358 9.25 18.25 9.25C18.6642 9.25 19 9.58579 19 10C19 14.9742 14.9742 19 10 19C5.02579 19 1 14.9742 1 10Z`,fill:`currentColor`,key:`p4wko0`}]]};var en=(()=>{class r extends VW{constructor(){super(),this._icon=nn}static ɵfac=function(n){return new(n||r)};static ɵcmp=(function(){let t=(l,c)=>c[1].key||l;function n(l,c){if(l&1&&(Tg(),wf(0,`path`)),l&2){let o=L0().$implicit;fc(`d`,o[1].d)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`fill-rule`,o[1].fillRule)(`clip-rule`,o[1].clipRule)(`stroke`,o[1].stroke)(`stroke-width`,o[1].strokeWidth)(`stroke-opacity`,o[1].strokeOpacity)(`opacity`,o[1].opacity)}}function i(l,c){if(l&1&&(Tg(),wf(0,`circle`)),l&2){let o=L0().$implicit;fc(`cx`,o[1].cx)(`cy`,o[1].cy)(`r`,o[1].r)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function S(l,c){if(l&1&&(Tg(),wf(0,`rect`)),l&2){let o=L0().$implicit;fc(`x`,o[1].x)(`y`,o[1].y)(`width`,o[1].width)(`height`,o[1].height)(`rx`,o[1].rx)(`ry`,o[1].ry)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function N(l,c){if(l&1&&(Tg(),wf(0,`line`)),l&2){let o=L0().$implicit;fc(`x1`,o[1].x1)(`y1`,o[1].y1)(`x2`,o[1].x2)(`y2`,o[1].y2)(`stroke`,o[1].stroke)(`stroke-opacity`,o[1].strokeOpacity)(`opacity`,o[1].opacity)}}function h(l,c){if(l&1&&(Tg(),wf(0,`polyline`)),l&2){let o=L0().$implicit;fc(`points`,o[1].points)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function H(l,c){if(l&1&&(Tg(),wf(0,`polygon`)),l&2){let o=L0().$implicit;fc(`points`,o[1].points)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function G(l,c){if(l&1&&(Tg(),wf(0,`ellipse`)),l&2){let o=L0().$implicit;fc(`cx`,o[1].cx)(`cy`,o[1].cy)(`rx`,o[1].rx)(`ry`,o[1].ry)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function L(l,c){if(l&1&&D0(0,n,1,9,`path`)(1,i,1,6,`circle`)(2,S,1,9,`rect`)(3,N,1,7,`line`)(4,h,1,4,`polyline`)(5,H,1,4,`polygon`)(6,G,1,7,`ellipse`),l&2){let o,Q=c.$implicit;w0((o=Q[0])===`path`?0:o===`circle`?1:o===`rect`?2:o===`line`?3:o===`polyline`?4:o===`polygon`?5:o===`ellipse`?6:-1)}}return pf({type:r,selectors:[[`svg`,`data-p-icon`,`spinner`]],features:[yv],decls:2,vars:0,template:function(c,o){c&1&&I0(0,L,7,1,null,null,t),c&2&&T0(o.iconNodes())},encapsulation:2,changeDetection:1})})()}return r})();var rn=class ft extends SW{autofocus=gt(!1,{alias:`pAutoFocus`,transform:eM});focused=!1;host=D(pt);onAfterContentChecked(){this.autofocus()===!1?this.host.nativeElement.removeAttribute(`autofocus`):this.host.nativeElement.setAttribute(`autofocus`,!0),this.focused||this.autoFocus()}onAfterViewChecked(){this.focused||this.autoFocus()}autoFocus(){p3(this.platformId)&&this.autofocus()&&setTimeout(()=>{let t=rW.getFocusableElements(this.host?.nativeElement);t.length===0&&this.host.nativeElement.focus(),t.length>0&&t[0].focus(),this.focused=!0})}static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(ft)))(i||ft)}})();static ɵdir=Ot({type:ft,selectors:[[``,`pAutoFocus`,``]],inputs:{autofocus:[1,`pAutoFocus`,`autofocus`]},features:[yv]})};var mn=`
    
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

`;var yn={root:({instance:r})=>{let v=r.value(),t=r.size(),n=r.badgeSize(),i=r.severity();return[`p-badge p-component`,{"p-badge-circle":le(v)&&String(v).length===1,"p-badge-dot":us(v),"p-badge-sm":t===`small`||n===`small`,"p-badge-lg":t===`large`||n===`large`,"p-badge-xl":t===`xlarge`||n===`xlarge`,"p-badge-info":i===`info`,"p-badge-success":i===`success`,"p-badge-warn":i===`warn`,"p-badge-danger":i===`danger`,"p-badge-secondary":i===`secondary`,"p-badge-contrast":i===`contrast`}]}};var dn=class et extends Vo{name=`badge`;style=mn;classes=yn;static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(et)))(i||et)}})();static ɵprov=T({token:et,factory:et.ɵfac})};var ln=new C(`BADGE_INSTANCE`);var St=class U extends SW{componentName=`Badge`;$pcBadge=D(ln,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=D(OW,{self:!0});badgeSize=gt();size=gt();severity=gt();value=gt();badgeDisabled=gt(!1,{transform:eM});_componentStyle=D(dn);displayStyle=Fe(()=>this.badgeDisabled()?`none`:null);dataP=Fe(()=>{let t=this.value(),n=this.severity(),i=this.size();return this.cn({circle:t!=null&&String(t).length===1,empty:t==null,disabled:this.badgeDisabled(),[n]:n,[i]:i})});onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptms([`host`,`root`]))}static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(U)))(i||U)}})();static ɵcmp=pf({type:U,selectors:[[`p-badge`]],hostVars:5,hostBindings:function(n,i){n&2&&(fc(`data-p`,i.dataP()),Yi(i.cx(`root`)),pc(`display`,i.displayStyle()))},inputs:{badgeSize:[1,`badgeSize`],size:[1,`size`],severity:[1,`severity`],value:[1,`value`],badgeDisabled:[1,`badgeDisabled`]},features:[_f([dn,{provide:ln,useExisting:U},{provide:PA,useExisting:U}]),i0([OW]),yv],decls:1,vars:1,template:function(n,i){n&1&&c_(0),n&2&&Wv(i.value())},dependencies:[F5],encapsulation:2})};var sn=class It{static ɵfac=function(n){return new(n||It)};static ɵmod=Kt$1({type:It});static ɵinj=St$1({imports:[St,F5,F5]})};var xn={root:({instance:r})=>{let v=r.hasIcon(),t=r.label(),n=r.buttonProps(),i=r.loading(),S=r.link(),N=r.severity(),h=r.raised(),H=r.rounded(),G=r.text(),L=r.variant(),l=r.outlined(),c=r.size(),o=r.plain(),Q=r.badge(),vt=r.hasFluid(),it=r.iconPos();return[`p-button p-component`,{"p-button-icon-only":v&&!t&&!n?.label&&!Q,"p-button-vertical":(it===`top`||it===`bottom`)&&t,"p-button-loading":i||n?.loading,"p-button-link":S||n?.link,[`p-button-${N||n?.severity}`]:N||n?.severity,"p-button-raised":h||n?.raised,"p-button-rounded":H||n?.rounded,"p-button-text":G||L===`text`||n?.text||n?.variant===`text`,"p-button-outlined":l||L===`outlined`||n?.outlined||n?.variant===`outlined`,"p-button-sm":c===`small`||n?.size===`small`,"p-button-lg":c===`large`||n?.size===`large`,"p-button-plain":o||n?.plain,"p-button-fluid":vt}]},loadingIcon:`p-button-loading-icon`,icon:({instance:r})=>{let v=r.iconPos(),t=r.buttonProps(),n=r.label();return[`p-button-icon`,{[`p-button-icon-${v||t?.iconPos}`]:n||t?.label,"p-button-icon-left":(v===`left`||t?.iconPos===`left`)&&n||t?.label,"p-button-icon-right":(v===`right`||t?.iconPos===`right`)&&n||t?.label,"p-button-icon-top":(v===`top`||t?.iconPos===`top`)&&n||t?.label,"p-button-icon-bottom":(v===`bottom`||t?.iconPos===`bottom`)&&n||t?.label}]},spinnerIcon:({instance:r})=>Object.entries(r.cx(`icon`)).filter(([,v])=>!!v).reduce((v,[t])=>v+` ${t}`,`p-button-loading-icon`),label:`p-button-label`};var un=class ot extends Vo{name=`button`;style=tn;classes=xn;static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(ot)))(i||ot)}})();static ɵprov=T({token:ot,factory:ot.ɵfac})};var cn=new C(`BUTTON_INSTANCE`);var Bn=class V extends SW{componentName=`Button`;hostName=gt(``);$pcButton=D(cn,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=D(OW,{self:!0});_componentStyle=D(un);type=gt(`button`);badge=gt();disabled=gt(!1,{transform:eM});raised=gt(!1,{transform:eM});rounded=gt(!1,{transform:eM});text=gt(!1,{transform:eM});plain=gt(!1,{transform:eM});outlined=gt(!1,{transform:eM});link=gt(!1,{transform:eM});tabindex=gt(0,{transform:tM});size=gt();variant=gt();style=gt();styleClass=gt();badgeSeverity=gt(`secondary`);ariaLabel=gt();autofocus=gt(!1,{transform:eM});iconPos=gt(`left`);icon=gt();label=gt();loading=gt(!1,{transform:eM});loadingIcon=gt();severity=gt();buttonProps=gt();fluid=gt(void 0,{transform:eM});iconOnly=gt(!1,{transform:eM});onClick=FH();onFocus=FH();onBlur=FH();contentTemplate=jH(`content`,{descendants:!1});loadingIconTemplate=jH(`loadingicon`,{descendants:!1});iconTemplate=jH(`icon`,{descendants:!1});pcFluid=D(Yt,{optional:!0,host:!0,skipSelf:!0});hasFluid=Fe(()=>this.fluid()??!!this.pcFluid);$type=Fe(()=>this.type()||this.buttonProps()?.type);$ariaLabel=Fe(()=>this.ariaLabel()||this.buttonProps()?.ariaLabel);mergedStyle=Fe(()=>this.style()||this.buttonProps()?.style);$disabled=Fe(()=>this.disabled()||this.loading()||this.buttonProps()?.disabled);$severity=Fe(()=>this.severity()||this.buttonProps()?.severity);$tabindex=Fe(()=>this.tabindex()||this.buttonProps()?.tabindex);$autofocus=Fe(()=>this.autofocus()||this.buttonProps()?.autofocus);$loading=Fe(()=>this.loading()||this.buttonProps()?.loading);$icon=Fe(()=>this.icon()||this.buttonProps()?.icon);$label=Fe(()=>this.label()||this.buttonProps()?.label);$badge=Fe(()=>this.badge()||this.buttonProps()?.badge);$loadingIcon=Fe(()=>this.loadingIcon()||this.buttonProps()?.loadingIcon);$badgeSeverity=Fe(()=>this.badgeSeverity()||this.buttonProps()?.badgeSeverity);showLabel=Fe(()=>!this.contentTemplate()&&this.$label());showBadge=Fe(()=>!this.contentTemplate()&&this.$badge());hasIcon=Fe(()=>this.$icon()||this.iconTemplate()||this.loadingIcon()||this.loadingIconTemplate());$outlined=Fe(()=>this.outlined()||this.variant()===`outlined`||this.buttonProps()?.outlined||this.buttonProps()?.variant===`outlined`);$text=Fe(()=>this.text()||this.variant()===`text`||this.buttonProps()?.text||this.buttonProps()?.variant===`text`);$iconOnly=Fe(()=>this.iconOnly()||this.hasIcon()&&!this.$label()&&!this.$badge());dataP=Fe(()=>this.cn({[this.size()]:this.size(),"icon-only":this.$iconOnly(),loading:this.$loading(),fluid:this.hasFluid(),rounded:this.rounded(),raised:this.raised(),outlined:this.$outlined(),text:this.$text(),link:this.link(),vertical:(this.iconPos()===`top`||this.iconPos()===`bottom`)&&this.$label()}));dataIconP=Fe(()=>this.cn({[this.iconPos()]:this.iconPos(),[this.size()]:this.size()}));dataLabelP=Fe(()=>this.cn({[this.size()]:this.size(),"icon-only":this.$iconOnly()}));onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptm(`host`))}getLoadingIconTemplateContext(){return{class:this.cx(`loadingIcon`),pt:this.ptm(`loadingIcon`)}}getIconTemplateContext(){let t=this.cx(`icon`);return{class:t&&this.cn(t,this.$icon()),pt:this.ptm(`icon`)}}static ɵfac=(()=>{let t;return function(i){return(t||(t=Fr(V)))(i||V)}})();static ɵcmp=(function(){let t=[`content`],n=[`loadingicon`],i=[`icon`],S=[`*`];function N(a,p){a&1&&Iv(0)}function h(a,p){if(a&1&&Sv(0,`span`,5),a&2){let e=L0(3);Yi(e.cn(e.cx(`loadingIcon`),`pi-spin`,e.$loadingIcon())),wv(`pBind`,e.ptm(`loadingIcon`)),fc(`aria-hidden`,!0)}}function H(a,p){if(a&1&&(Tg(),Sv(0,`svg`,6)),a&2){let e=L0(3);Yi(e.cn(e.cx(`loadingIcon`),e.cx(`spinnerIcon`))),wv(`spin`,!0)(`pBind`,e.ptm(`loadingIcon`)),fc(`aria-hidden`,!0)}}function G(a,p){if(a&1&&D0(0,h,1,4,`span`,2)(1,H,1,5,`svg`,4),a&2){let e=L0(2);w0(e.$loadingIcon()?0:1)}}function L(a,p){a&1&&Iv(0)}function l(a,p){if(a&1&&Ev(0,L,1,0,`ng-container`,7),a&2){let e=L0(2);wv(`ngTemplateOutlet`,e.loadingIconTemplate())(`ngTemplateOutletContext`,e.getLoadingIconTemplateContext())}}function c(a,p){if(a&1&&D0(0,G,2,1)(1,l,1,2,`ng-container`),a&2){let e=L0();w0(e.loadingIconTemplate()?1:0)}}function o(a,p){if(a&1&&Sv(0,`span`,5),a&2){let e=L0(2);Yi(e.cn(e.cx(`icon`),e.$icon())),wv(`pBind`,e.ptm(`icon`)),fc(`data-p`,e.dataIconP())}}function Q(a,p){a&1&&Iv(0)}function vt(a,p){if(a&1&&Ev(0,Q,1,0,`ng-container`,7),a&2){let e=L0(2);wv(`ngTemplateOutlet`,e.iconTemplate())(`ngTemplateOutletContext`,e.getIconTemplateContext())}}function it(a,p){if(a&1&&(D0(0,o,1,4,`span`,2),D0(1,vt,1,2,`ng-container`)),a&2){let e=L0();w0(e.$icon()&&!e.iconTemplate()?0:-1),yI(),w0(!e.icon()&&e.iconTemplate()?1:-1)}}function pn(a,p){if(a&1&&(tc(0,`span`,5),c_(1),Ef()),a&2){let e=L0();Yi(e.cx(`label`)),wv(`pBind`,e.ptm(`label`)),fc(`aria-hidden`,e.$icon()&&!e.$label())(`data-p`,e.dataLabelP()),yI(),Wv(e.$label())}}function bn(a,p){if(a&1&&Sv(0,`p-badge`,3),a&2){let e=L0();wv(`value`,e.$badge())(`severity`,e.$badgeSeverity())(`pt`,e.ptm(`pcBadge`))(`unstyled`,e.unstyled())}}return pf({type:V,selectors:[[`p-button`]],contentQueries:function(p,e,O){p&1&&xv(O,e.contentTemplate,t,4)(O,e.loadingIconTemplate,n,4)(O,e.iconTemplate,i,4),p&2&&$0(3)},inputs:{hostName:[1,`hostName`],type:[1,`type`],badge:[1,`badge`],disabled:[1,`disabled`],raised:[1,`raised`],rounded:[1,`rounded`],text:[1,`text`],plain:[1,`plain`],outlined:[1,`outlined`],link:[1,`link`],tabindex:[1,`tabindex`],size:[1,`size`],variant:[1,`variant`],style:[1,`style`],styleClass:[1,`styleClass`],badgeSeverity:[1,`badgeSeverity`],ariaLabel:[1,`ariaLabel`],autofocus:[1,`autofocus`],iconPos:[1,`iconPos`],icon:[1,`icon`],label:[1,`label`],loading:[1,`loading`],loadingIcon:[1,`loadingIcon`],severity:[1,`severity`],buttonProps:[1,`buttonProps`],fluid:[1,`fluid`],iconOnly:[1,`iconOnly`]},outputs:{onClick:`onClick`,onFocus:`onFocus`,onBlur:`onBlur`},features:[_f([un,{provide:cn,useExisting:V},{provide:PA,useExisting:V}]),i0([OW]),yv],ngContentSelectors:S,decls:7,vars:18,consts:[[`pRipple`,``,3,`click`,`focus`,`blur`,`disabled`,`pAutoFocus`,`pBind`],[4,`ngTemplateOutlet`],[3,`class`,`pBind`],[3,`value`,`severity`,`pt`,`unstyled`],[`data-p-icon`,`spinner`,3,`class`,`spin`,`pBind`],[3,`pBind`],[`data-p-icon`,`spinner`,3,`spin`,`pBind`],[4,`ngTemplateOutlet`,`ngTemplateOutletContext`]],template:function(p,e){p&1&&(Mv(),tc(0,`button`,0),Tv(`click`,function(W){return e.onClick.emit(W)})(`focus`,function(W){return e.onFocus.emit(W)})(`blur`,function(W){return e.onBlur.emit(W)}),Nv(1),Ev(2,N,1,0,`ng-container`,1),D0(3,c,2,1),D0(4,it,2,2),D0(5,pn,2,6,`span`,2),D0(6,bn,1,4,`p-badge`,3),Ef()),p&2&&(If(e.mergedStyle()),Yi(e.cn(e.cx(`root`),e.styleClass(),e.buttonProps()?.styleClass)),wv(`disabled`,e.$disabled())(`pAutoFocus`,e.$autofocus())(`pBind`,e.ptm(`root`)),fc(`type`,e.$type())(`aria-label`,e.$ariaLabel())(`tabindex`,e.$tabindex())(`data-p`,e.dataP())(`data-p-disabled`,e.$disabled())(`data-p-severity`,e.$severity()),yI(2),wv(`ngTemplateOutlet`,e.contentTemplate()),yI(),w0(e.$loading()?3:-1),yI(),w0(e.$loading()?-1:4),yI(),w0(e.showLabel()?5:-1),yI(),w0(e.showBadge()?6:-1))},dependencies:[wM,Kt,rn,en,sn,St,OW],encapsulation:2})})()};var Le=class Dt{static ɵfac=function(n){return new(n||Dt)};static ɵmod=Kt$1({type:Dt});static ɵinj=St$1({imports:[Bn]})};export{Le as n,Yt as r,Bn as t};