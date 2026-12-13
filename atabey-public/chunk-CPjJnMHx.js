import{t as R}from"./chunk-DBIEhxnV.js";import{$n as yt,$t as fC,At as Vt,B as Cg,D as y,Dn as rb,E as b,Et as UC,Fn as tC,Jn as wo,Kn as wg,Lt as Zn,M as $b,N as $i,Ot as Uj,Q as Ig,Qn as yg,R as Bj,St as Sg,T as at,Un as w,V as Cu,Vn as vT,Vt as _s,X as Hb,Xn as yC,Y as Gg,Yn as xC,Z as Hj,Zn as yf,Zt as dg,_n as nl,a as bi,an as gg,c as hi,d as qo,dn as il,f as wa,ft as OC,hn as ms,ht as Pw,i as Qn,in as gC,it as KE,l as ki,ln as iC,m as yi,mn as mB,n as $i$1,o as es,p as wi,pt as Os,r as Ci,rn as g,rt as Jw,s as ha,sn as hC,st as Lg,t as B,u as qe,ut as Ng,vn as oC,wt as Tg,yt as R$1}from"./main-Q7UQ5EE5.js";var ln=`
    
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
`;var sn={root:`p-ink`};var Gt=class W extends qe{name=`ripple`;style=ln;classes=sn;static ɵfac=(()=>{let t;return function(r){return(t||(t=Cu(W)))(r||W)}})();static ɵprov=R$1({token:W,factory:W.ɵfac})};var Qt=class mt extends ha{componentName=`Ripple`;_componentStyle=g(Gt);animationListener;mouseDownListener;timeout;constructor(){super(),$i(()=>{mB(this.platformId)&&(this.config.ripple()?yt(()=>{this.getInk()||(this.create(),this.mouseDownListener=this.renderer.listen(this.el.nativeElement,`mousedown`,this.onMouseDown.bind(this)))}):this.remove())})}onMouseDown(t){let n=this.getInk();if(!n||this.document.defaultView?.getComputedStyle(n,null).display===`none`)return;if(this.$unstyled()||es(n,this.pcn(`p-ink-active`)),n.setAttribute(`data-p-ink-active`,`false`),!bi(n)&&!$i$1(n)){let y=Math.max(yi(this.el.nativeElement),Ci(this.el.nativeElement));n.style.height=y+`px`,n.style.width=y+`px`}let r=wi(this.el.nativeElement),_=t.pageX-r.left+this.document.body.scrollTop-$i$1(n)/2,C=t.pageY-r.top+this.document.body.scrollLeft-bi(n)/2;this.renderer.setStyle(n,`top`,C+`px`),this.renderer.setStyle(n,`left`,_+`px`),this.$unstyled()||Qn(n,this.pcn(`p-ink-active`)),n.setAttribute(`data-p-ink-active`,`true`),this.timeout=setTimeout(()=>{let y=this.getInk();y&&(this.$unstyled()||es(y,this.pcn(`p-ink-active`)),y.setAttribute(`data-p-ink-active`,`false`))},401)}getInk(){let t=this.el.nativeElement.children;for(let n=0;n<t.length;n++)if(t[n].getAttribute(`data-p-ink`)===`true`)return t[n];return null}resetInk(){let t=this.getInk();t&&(this.$unstyled()||es(t,this.pcn(`p-ink-active`)),t.setAttribute(`data-p-ink-active`,`false`))}onAnimationEnd(t){this.timeout&&clearTimeout(this.timeout),this.$unstyled()||es(t.currentTarget,this.pcn(`p-ink-active`)),t.currentTarget.setAttribute(`data-p-ink-active`,`false`)}create(){let t=this.renderer.createElement(`span`);this.renderer.addClass(t,this.pcn(`p-ink`)),this.renderer.appendChild(this.el.nativeElement,t),this.renderer.setAttribute(t,`data-p-ink`,`true`),this.renderer.setAttribute(t,`data-p-ink-active`,`false`),this.renderer.setAttribute(t,`aria-hidden`,`true`),this.renderer.setAttribute(t,`role`,`presentation`),this.animationListener||(this.animationListener=this.renderer.listen(t,`animationend`,this.onAnimationEnd.bind(this)))}remove(){let t=this.getInk();t&&(this.mouseDownListener&&this.mouseDownListener(),this.animationListener&&this.animationListener(),this.mouseDownListener=null,this.animationListener=null,ki(t))}onDestroy(){this.config&&this.config.ripple()&&this.remove()}static ɵfac=function(n){return new(n||mt)};static ɵdir=_s({type:mt,selectors:[[``,`pRipple`,``]],hostVars:2,hostBindings:function(n,r){n&2&&OC(r.pcn(`p-ripple`))},features:[rb([Gt]),gg]})};var Wt=`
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
`;var Xt={name:`spinner`,meta:{tags:[`spinner`,`loading`,`process`,`wait`,`buffering`]},svg:{xmlns:`http://www.w3.org/2000/svg`,width:20,height:20,viewBox:`0 0 20 20`,fill:`none`},nodes:[[`path`,{d:`M1 10C1 5.02579 5.02579 1 10 1C12.3905 1 14.562 1.9393 16.1738 3.45312C16.4756 3.73669 16.4905 4.21178 16.207 4.51367C15.9235 4.81558 15.4484 4.83039 15.1465 4.54688C13.7983 3.2807 11.9895 2.5 10 2.5C5.85421 2.5 2.5 5.85421 2.5 10C2.5 14.1458 5.85421 17.5 10 17.5C14.1458 17.5 17.5 14.1458 17.5 10C17.5 9.58579 17.8358 9.25 18.25 9.25C18.6642 9.25 19 9.58579 19 10C19 14.9742 14.9742 19 10 19C5.02579 19 1 14.9742 1 10Z`,fill:`currentColor`,key:`p4wko0`}]]};var Yt=(()=>{class i extends B{constructor(){super(),this._icon=Xt}static ɵfac=function(n){return new(n||i)};static ɵcmp=(function(){let t=(l,c)=>c[1].key||l;function n(l,c){if(l&1&&(yf(),il(0,`path`)),l&2){let o=fC().$implicit;Ig(`d`,o[1].d)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`fill-rule`,o[1].fillRule)(`clip-rule`,o[1].clipRule)(`stroke`,o[1].stroke)(`stroke-width`,o[1].strokeWidth)(`stroke-opacity`,o[1].strokeOpacity)(`opacity`,o[1].opacity)}}function r(l,c){if(l&1&&(yf(),il(0,`circle`)),l&2){let o=fC().$implicit;Ig(`cx`,o[1].cx)(`cy`,o[1].cy)(`r`,o[1].r)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function _(l,c){if(l&1&&(yf(),il(0,`rect`)),l&2){let o=fC().$implicit;Ig(`x`,o[1].x)(`y`,o[1].y)(`width`,o[1].width)(`height`,o[1].height)(`rx`,o[1].rx)(`ry`,o[1].ry)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function C(l,c){if(l&1&&(yf(),il(0,`line`)),l&2){let o=fC().$implicit;Ig(`x1`,o[1].x1)(`y1`,o[1].y1)(`x2`,o[1].x2)(`y2`,o[1].y2)(`stroke`,o[1].stroke)(`stroke-opacity`,o[1].strokeOpacity)(`opacity`,o[1].opacity)}}function y(l,c){if(l&1&&(yf(),il(0,`polyline`)),l&2){let o=fC().$implicit;Ig(`points`,o[1].points)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function R(l,c){if(l&1&&(yf(),il(0,`polygon`)),l&2){let o=fC().$implicit;Ig(`points`,o[1].points)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function U(l,c){if(l&1&&(yf(),il(0,`ellipse`)),l&2){let o=fC().$implicit;Ig(`cx`,o[1].cx)(`cy`,o[1].cy)(`rx`,o[1].rx)(`ry`,o[1].ry)(`fill`,o[1].fill)(`fill-opacity`,o[1].fillOpacity)(`opacity`,o[1].opacity)}}function w(l,c){if(l&1&&Jw(0,n,1,9,`path`)(1,r,1,6,`circle`)(2,_,1,9,`rect`)(3,C,1,7,`line`)(4,y,1,4,`polyline`)(5,R,1,4,`polygon`)(6,U,1,7,`ellipse`),l&2){let o,j=c.$implicit;tC((o=j[0])===`path`?0:o===`circle`?1:o===`rect`?2:o===`line`?3:o===`polyline`?4:o===`polygon`?5:o===`ellipse`?6:-1)}}return dg({type:i,selectors:[[`svg`,`data-p-icon`,`spinner`]],features:[gg],decls:2,vars:0,template:function(c,o){c&1&&oC(0,w,7,1,null,null,t),c&2&&iC(o.iconNodes())},encapsulation:2,changeDetection:1})})()}return i})();var Jt=class ct extends ha{autofocus=Hj(!1,{alias:`pAutoFocus`,transform:Hb});focused=!1;host=g(Vt);onAfterContentChecked(){this.autofocus()===!1?this.host.nativeElement.removeAttribute(`autofocus`):this.host.nativeElement.setAttribute(`autofocus`,!0),this.focused||this.autoFocus()}onAfterViewChecked(){this.focused||this.autoFocus()}autoFocus(){mB(this.platformId)&&this.autofocus()&&setTimeout(()=>{let t=qo.getFocusableElements(this.host?.nativeElement);t.length===0&&this.host.nativeElement.focus(),t.length>0&&t[0].focus(),this.focused=!0})}static ɵfac=(()=>{let t;return function(r){return(t||(t=Cu(ct)))(r||ct)}})();static ɵdir=_s({type:ct,selectors:[[``,`pAutoFocus`,``]],inputs:{autofocus:[1,`pAutoFocus`,`autofocus`]},features:[gg]})};var cn=`
    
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

`;var pn={root:({instance:i})=>{let f=i.value(),t=i.size(),n=i.badgeSize(),r=i.severity();return[`p-badge p-component`,{"p-badge-circle":y(f)&&String(f).length===1,"p-badge-dot":b(f),"p-badge-sm":t===`small`||n===`small`,"p-badge-lg":t===`large`||n===`large`,"p-badge-xl":t===`xlarge`||n===`xlarge`,"p-badge-info":r===`info`,"p-badge-success":r===`success`,"p-badge-warn":r===`warn`,"p-badge-danger":r===`danger`,"p-badge-secondary":r===`secondary`,"p-badge-contrast":r===`contrast`}]}};var tn=class X extends qe{name=`badge`;style=cn;classes=pn;static ɵfac=(()=>{let t;return function(r){return(t||(t=Cu(X)))(r||X)}})();static ɵprov=R$1({token:X,factory:X.ɵfac})};var nn=new w(`BADGE_INSTANCE`);var xt=class z extends ha{componentName=`Badge`;$pcBadge=g(nn,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=g(wa,{self:!0});badgeSize=Hj();size=Hj();severity=Hj();value=Hj();badgeDisabled=Hj(!1,{transform:Hb});_componentStyle=g(tn);displayStyle=Os(()=>this.badgeDisabled()?`none`:null);dataP=Os(()=>{let t=this.value(),n=this.severity(),r=this.size();return this.cn({circle:t!=null&&String(t).length===1,empty:t==null,disabled:this.badgeDisabled(),[n]:n,[r]:r})});onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptms([`host`,`root`]))}static ɵfac=(()=>{let t;return function(r){return(t||(t=Cu(z)))(r||z)}})();static ɵcmp=dg({type:z,selectors:[[`p-badge`]],hostVars:5,hostBindings:function(n,r){n&2&&(Ig(`data-p`,r.dataP()),OC(r.cx(`root`)),Lg(`display`,r.displayStyle()))},inputs:{badgeSize:[1,`badgeSize`],size:[1,`size`],severity:[1,`severity`],value:[1,`value`],badgeDisabled:[1,`badgeDisabled`]},features:[rb([tn,{provide:nn,useExisting:z},{provide:hi,useExisting:z}]),Pw([wa]),gg],decls:1,vars:1,template:function(n,r){n&1&&UC(0),n&2&&Gg(r.value())},dependencies:[at],encapsulation:2})};var en=class ht{static ɵfac=function(n){return new(n||ht)};static ɵmod=wo({type:ht});static ɵinj=Zn({imports:[xt,at,at]})};var gn={root:({instance:i})=>{let f=i.hasIcon(),t=i.label(),n=i.buttonProps(),r=i.loading(),_=i.link(),C=i.severity(),y=i.raised(),R=i.rounded(),U=i.text(),w=i.variant(),l=i.outlined(),c=i.size(),o=i.plain(),j=i.badge(),pt=i.hasFluid(),Z=i.iconPos();return[`p-button p-component`,{"p-button-icon-only":f&&!t&&!n?.label&&!j,"p-button-vertical":(Z===`top`||Z===`bottom`)&&t,"p-button-loading":r||n?.loading,"p-button-link":_||n?.link,[`p-button-${C||n?.severity}`]:C||n?.severity,"p-button-raised":y||n?.raised,"p-button-rounded":R||n?.rounded,"p-button-text":U||w===`text`||n?.text||n?.variant===`text`,"p-button-outlined":l||w===`outlined`||n?.outlined||n?.variant===`outlined`,"p-button-sm":c===`small`||n?.size===`small`,"p-button-lg":c===`large`||n?.size===`large`,"p-button-plain":o||n?.plain,"p-button-fluid":pt}]},loadingIcon:`p-button-loading-icon`,icon:({instance:i})=>{let f=i.iconPos(),t=i.buttonProps(),n=i.label();return[`p-button-icon`,{[`p-button-icon-${f||t?.iconPos}`]:n||t?.label,"p-button-icon-left":(f===`left`||t?.iconPos===`left`)&&n||t?.label,"p-button-icon-right":(f===`right`||t?.iconPos===`right`)&&n||t?.label,"p-button-icon-top":(f===`top`||t?.iconPos===`top`)&&n||t?.label,"p-button-icon-bottom":(f===`bottom`||t?.iconPos===`bottom`)&&n||t?.label}]},spinnerIcon:({instance:i})=>Object.entries(i.cx(`icon`)).filter(([,f])=>!!f).reduce((f,[t])=>f+` ${t}`,`p-button-loading-icon`),label:`p-button-label`};var on=class Y extends qe{name=`button`;style=Wt;classes=gn;static ɵfac=(()=>{let t;return function(r){return(t||(t=Cu(Y)))(r||Y)}})();static ɵprov=R$1({token:Y,factory:Y.ɵfac})};var rn=new w(`BUTTON_INSTANCE`);var fn=class q extends ha{componentName=`Button`;hostName=Hj(``);$pcButton=g(rn,{optional:!0,skipSelf:!0})??void 0;bindDirectiveInstance=g(wa,{self:!0});_componentStyle=g(on);type=Hj(`button`);badge=Hj();disabled=Hj(!1,{transform:Hb});raised=Hj(!1,{transform:Hb});rounded=Hj(!1,{transform:Hb});text=Hj(!1,{transform:Hb});plain=Hj(!1,{transform:Hb});outlined=Hj(!1,{transform:Hb});link=Hj(!1,{transform:Hb});tabindex=Hj(0,{transform:$b});size=Hj();variant=Hj();style=Hj();styleClass=Hj();badgeSeverity=Hj(`secondary`);ariaLabel=Hj();autofocus=Hj(!1,{transform:Hb});iconPos=Hj(`left`);icon=Hj();label=Hj();loading=Hj(!1,{transform:Hb});loadingIcon=Hj();severity=Hj();buttonProps=Hj();fluid=Hj(void 0,{transform:Hb});iconOnly=Hj(!1,{transform:Hb});onClick=Bj();onFocus=Bj();onBlur=Bj();contentTemplate=Uj(`content`,{descendants:!1});loadingIconTemplate=Uj(`loadingicon`,{descendants:!1});iconTemplate=Uj(`icon`,{descendants:!1});pcFluid=g(R,{optional:!0,host:!0,skipSelf:!0});hasFluid=Os(()=>this.fluid()??!!this.pcFluid);$type=Os(()=>this.type()||this.buttonProps()?.type);$ariaLabel=Os(()=>this.ariaLabel()||this.buttonProps()?.ariaLabel);mergedStyle=Os(()=>this.style()||this.buttonProps()?.style);$disabled=Os(()=>this.disabled()||this.loading()||this.buttonProps()?.disabled);$severity=Os(()=>this.severity()||this.buttonProps()?.severity);$tabindex=Os(()=>this.tabindex()||this.buttonProps()?.tabindex);$autofocus=Os(()=>this.autofocus()||this.buttonProps()?.autofocus);$loading=Os(()=>this.loading()||this.buttonProps()?.loading);$icon=Os(()=>this.icon()||this.buttonProps()?.icon);$label=Os(()=>this.label()||this.buttonProps()?.label);$badge=Os(()=>this.badge()||this.buttonProps()?.badge);$loadingIcon=Os(()=>this.loadingIcon()||this.buttonProps()?.loadingIcon);$badgeSeverity=Os(()=>this.badgeSeverity()||this.buttonProps()?.badgeSeverity);showLabel=Os(()=>!this.contentTemplate()&&this.$label());showBadge=Os(()=>!this.contentTemplate()&&this.$badge());hasIcon=Os(()=>this.$icon()||this.iconTemplate()||this.loadingIcon()||this.loadingIconTemplate());$outlined=Os(()=>this.outlined()||this.variant()===`outlined`||this.buttonProps()?.outlined||this.buttonProps()?.variant===`outlined`);$text=Os(()=>this.text()||this.variant()===`text`||this.buttonProps()?.text||this.buttonProps()?.variant===`text`);$iconOnly=Os(()=>this.iconOnly()||this.hasIcon()&&!this.$label()&&!this.$badge());dataP=Os(()=>this.cn({[this.size()]:this.size(),"icon-only":this.$iconOnly(),loading:this.$loading(),fluid:this.hasFluid(),rounded:this.rounded(),raised:this.raised(),outlined:this.$outlined(),text:this.$text(),link:this.link(),vertical:(this.iconPos()===`top`||this.iconPos()===`bottom`)&&this.$label()}));dataIconP=Os(()=>this.cn({[this.iconPos()]:this.iconPos(),[this.size()]:this.size()}));dataLabelP=Os(()=>this.cn({[this.size()]:this.size(),"icon-only":this.$iconOnly()}));onAfterViewChecked(){this.bindDirectiveInstance.setAttrs(this.ptm(`host`))}getLoadingIconTemplateContext(){return{class:this.cx(`loadingIcon`),pt:this.ptm(`loadingIcon`)}}getIconTemplateContext(){let t=this.cx(`icon`);return{class:t&&this.cn(t,this.$icon()),pt:this.ptm(`icon`)}}static ɵfac=(()=>{let t;return function(r){return(t||(t=Cu(q)))(r||q)}})();static ɵcmp=(function(){let t=[`content`],n=[`loadingicon`],r=[`icon`],_=[`*`];function C(a,p){a&1&&Tg(0)}function y(a,p){if(a&1&&Cg(0,`span`,5),a&2){let e=fC(3);OC(e.cn(e.cx(`loadingIcon`),`pi-spin`,e.$loadingIcon())),wg(`pBind`,e.ptm(`loadingIcon`)),Ig(`aria-hidden`,!0)}}function R(a,p){if(a&1&&(yf(),Cg(0,`svg`,6)),a&2){let e=fC(3);OC(e.cn(e.cx(`loadingIcon`),e.cx(`spinnerIcon`))),wg(`spin`,!0)(`pBind`,e.ptm(`loadingIcon`)),Ig(`aria-hidden`,!0)}}function U(a,p){if(a&1&&Jw(0,y,1,4,`span`,2)(1,R,1,5,`svg`,4),a&2){let e=fC(2);tC(e.$loadingIcon()?0:1)}}function w(a,p){a&1&&Tg(0)}function l(a,p){if(a&1&&yg(0,w,1,0,`ng-container`,7),a&2){let e=fC(2);wg(`ngTemplateOutlet`,e.loadingIconTemplate())(`ngTemplateOutletContext`,e.getLoadingIconTemplateContext())}}function c(a,p){if(a&1&&Jw(0,U,2,1)(1,l,1,2,`ng-container`),a&2){let e=fC();tC(e.loadingIconTemplate()?1:0)}}function o(a,p){if(a&1&&Cg(0,`span`,5),a&2){let e=fC(2);OC(e.cn(e.cx(`icon`),e.$icon())),wg(`pBind`,e.ptm(`icon`)),Ig(`data-p`,e.dataIconP())}}function j(a,p){a&1&&Tg(0)}function pt(a,p){if(a&1&&yg(0,j,1,0,`ng-container`,7),a&2){let e=fC(2);wg(`ngTemplateOutlet`,e.iconTemplate())(`ngTemplateOutletContext`,e.getIconTemplateContext())}}function Z(a,p){if(a&1&&(Jw(0,o,1,4,`span`,2),Jw(1,pt,1,2,`ng-container`)),a&2){let e=fC();tC(e.$icon()&&!e.iconTemplate()?0:-1),KE(),tC(!e.icon()&&e.iconTemplate()?1:-1)}}function an(a,p){if(a&1&&(ms(0,`span`,5),UC(1),nl()),a&2){let e=fC();OC(e.cx(`label`)),wg(`pBind`,e.ptm(`label`)),Ig(`aria-hidden`,e.$icon()&&!e.$label())(`data-p`,e.dataLabelP()),KE(),Gg(e.$label())}}function dn(a,p){if(a&1&&Cg(0,`p-badge`,3),a&2){let e=fC();wg(`value`,e.$badge())(`severity`,e.$badgeSeverity())(`pt`,e.ptm(`pcBadge`))(`unstyled`,e.unstyled())}}return dg({type:q,selectors:[[`p-button`]],contentQueries:function(p,e,$){p&1&&Ng($,e.contentTemplate,t,4)($,e.loadingIconTemplate,n,4)($,e.iconTemplate,r,4),p&2&&yC(3)},inputs:{hostName:[1,`hostName`],type:[1,`type`],badge:[1,`badge`],disabled:[1,`disabled`],raised:[1,`raised`],rounded:[1,`rounded`],text:[1,`text`],plain:[1,`plain`],outlined:[1,`outlined`],link:[1,`link`],tabindex:[1,`tabindex`],size:[1,`size`],variant:[1,`variant`],style:[1,`style`],styleClass:[1,`styleClass`],badgeSeverity:[1,`badgeSeverity`],ariaLabel:[1,`ariaLabel`],autofocus:[1,`autofocus`],iconPos:[1,`iconPos`],icon:[1,`icon`],label:[1,`label`],loading:[1,`loading`],loadingIcon:[1,`loadingIcon`],severity:[1,`severity`],buttonProps:[1,`buttonProps`],fluid:[1,`fluid`],iconOnly:[1,`iconOnly`]},outputs:{onClick:`onClick`,onFocus:`onFocus`,onBlur:`onBlur`},features:[rb([on,{provide:rn,useExisting:q},{provide:hi,useExisting:q}]),Pw([wa]),gg],ngContentSelectors:_,decls:7,vars:18,consts:[[`pRipple`,``,3,`click`,`focus`,`blur`,`disabled`,`pAutoFocus`,`pBind`],[4,`ngTemplateOutlet`],[3,`class`,`pBind`],[3,`value`,`severity`,`pt`,`unstyled`],[`data-p-icon`,`spinner`,3,`class`,`spin`,`pBind`],[3,`pBind`],[`data-p-icon`,`spinner`,3,`spin`,`pBind`],[4,`ngTemplateOutlet`,`ngTemplateOutletContext`]],template:function(p,e){p&1&&(hC(),ms(0,`button`,0),Sg(`click`,function(V){return e.onClick.emit(V)})(`focus`,function(V){return e.onFocus.emit(V)})(`blur`,function(V){return e.onBlur.emit(V)}),gC(1),yg(2,C,1,0,`ng-container`,1),Jw(3,c,2,1),Jw(4,Z,2,2),Jw(5,an,2,6,`span`,2),Jw(6,dn,1,4,`p-badge`,3),nl()),p&2&&(xC(e.mergedStyle()),OC(e.cn(e.cx(`root`),e.styleClass(),e.buttonProps()?.styleClass)),wg(`disabled`,e.$disabled())(`pAutoFocus`,e.$autofocus())(`pBind`,e.ptm(`root`)),Ig(`type`,e.$type())(`aria-label`,e.$ariaLabel())(`tabindex`,e.$tabindex())(`data-p`,e.dataP())(`data-p-disabled`,e.$disabled())(`data-p-severity`,e.$severity()),KE(2),wg(`ngTemplateOutlet`,e.contentTemplate()),KE(),tC(e.$loading()?3:-1),KE(),tC(e.$loading()?-1:4),KE(),tC(e.showLabel()?5:-1),KE(),tC(e.showBadge()?6:-1))},dependencies:[vT,Qt,Jt,Yt,en,xt,wa],encapsulation:2})})()};var he=class Bt{static ɵfac=function(n){return new(n||Bt)};static ɵmod=wo({type:Bt});static ɵinj=Zn({imports:[fn]})};export{he as n,fn as t};