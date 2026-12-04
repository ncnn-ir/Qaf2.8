import '@material/web/all.js';
import {styles as typeStyles} from '@material/web/typography/md-typescale-styles.js';
document.adoptedStyleSheets.push(typeStyles.styleSheet);
const root=document.documentElement;
function apply(){
  const enabled=root.dataset.design==='material';
  root.style.setProperty('--md-sys-color-primary',getComputedStyle(root).getPropertyValue('--pri').trim()||'#6750a4');
  root.style.setProperty('--md-sys-color-on-primary','#fff');
  root.style.setProperty('--md-sys-color-surface',getComputedStyle(root).getPropertyValue('--surface1').trim()||'#fffbfe');
  root.style.setProperty('--md-sys-color-on-surface',getComputedStyle(root).getPropertyValue('--content-text').trim()||'#1d1b20');
  root.style.setProperty('--md-sys-color-surface-container',getComputedStyle(root).getPropertyValue('--surface2').trim()||'#f3edf7');
  root.style.setProperty('--md-sys-color-outline',getComputedStyle(root).getPropertyValue('--content-border').trim()||'#79747e');
  document.querySelectorAll('[data-material-only]').forEach(el=>el.hidden=!enabled);
  if(enabled) mountPreview();
}
function mountPreview(){
  const settings=document.querySelector('#settingsModal .settings-grid');
  if(!settings||document.querySelector('#qafMaterialWebPreview'))return;
  const box=document.createElement('section');
  box.id='qafMaterialWebPreview';box.dataset.materialOnly='true';box.hidden=root.dataset.design!=='material';box.className='settings-row';box.style.cssText='grid-column:1/-1;display:grid;gap:12px';
  box.innerHTML='<div><b>Material Web · کامپوننت‌های واقعی</b><p class="tiny muted">این بخش با Web Components رسمی Material 3 ساخته شده است؛ وضعیت بارگذاری کتابخانه در همین‌جا نمایش داده می‌شود.</p></div><div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center"><md-filled-button id="qafMdTest">دکمه Material</md-filled-button><md-outlined-button id="qafMdDialog">نمایش دیالوگ</md-outlined-button><md-outlined-text-field id="qafMdField" label="ورودی آزمایشی" supporting-text="نمونه فیلد واقعی Material"></md-outlined-text-field><md-checkbox id="qafMdCheck""></md-checkbox><label for="qafMdCheck">فعال</label></div><div id="qafMdStatus" class="tiny muted">Material Web بارگذاری شد.</div><md-dialog id="qafMdSampleDialog"><div slot="headline">Material 3 Dialog</div><div slot="content">این دیالوگ از کامپوننت رسمی md-dialog استفاده می‌کند.</div><div slot="actions"><md-text-button id="qafMdClose">بستن</md-text-button></div></md-dialog>';
  settings.append(box);
  box.querySelector('#qafMdTest').addEventListener('click',()=>{box.querySelector('#qafMdStatus').textContent='کامپوننت دکمه Material فعال است.'});
  box.querySelector('#qafMdDialog').addEventListener('click',()=>box.querySelector('#qafMdSampleDialog').show());
  box.querySelector('#qafMdClose').addEventListener('click',()=>box.querySelector('#qafMdSampleDialog').close());
}
const observer=new MutationObserver(apply);observer.observe(root,{attributes:true,attributeFilter:['data-design','data-theme']});
window.QafMaterialWeb={ready:true,version:'2.5.0',apply};
window.dispatchEvent(new CustomEvent('qaf-material-ready'));
apply();
