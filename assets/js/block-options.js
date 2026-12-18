(() => {
  'use strict';
  const dialog = document.getElementById('block-options-dialog');
  const fields = JSON.parse(dialog.dataset.fields);
  function node(parent, tag, text = '') {
    const el = document.createElement(tag);
    el.textContent = text;
    parent.append(el);
    return el;
  }
  function select(parent, values, current) {
    const el = node(parent, 'select');
    for (const [key, label] of Object.entries(values)) el.add(new Option(label,key));
    el.value = current;
    return el;
  }
  function groupEditor(form, settings, button) {
    const local = button.dataset.library !== '1';
    const group = settings.group || JSON.parse(button.dataset.defaults).group || {mode:'all',fields:{}};
    const modes = {all:'Все публичные поля',include:'Только отмеченные',exclude:'Все, кроме отмеченных'};
    if (local) modes.inherit = 'Как в библиотеке блоков';
    node(form,'p', local ? 'Изменения коснутся только этого размещения. Для переноса поля выберите «Все, кроме отмеченных», отметьте поле и добавьте его отдельным блоком.' :
      'Настройки действуют во всех размещениях, которые используют состав из библиотеки.');
    const mode = select(form,modes,local && !settings.group ? 'inherit' : group.mode);
    const area = node(form,'div');
    node(area,'p','Пустой порядок сохраняет порядок типа материала. Меньшее число ставит поле выше. Фильтр по типу меняет только список на экране.');
    const types = [...new Set(fields.map(f=>f.type_label))];
    const filter = select(area,{'':'Все типы материалов',...Object.fromEntries(types.map((t,i)=>[i+1,t]))},'');
    const table = node(node(area,'div'),'table');
    table.parentNode.className='table-wrap';
    const head = table.createTHead().insertRow();
    for (const text of ['Выбор','Тип и поле','Показать название','Порядок']) node(head,'th',text);
    const body = table.createTBody();
    const rows = fields.map(f=>{
      const row = body.insertRow();
      const data = group.fields[f.id] || {};
      const checked = node(row.insertCell(),'input');
      checked.type='checkbox'; checked.checked=!!data.checked;
      row.insertCell().textContent=f.type_label+' — '+f.label;
      const label = node(row.insertCell(),'input');
      label.type='checkbox'; label.checked=data.label!==false;
      const weight = node(row.insertCell(),'input');
      weight.type='number'; weight.min=-10000; weight.max=10000;
      weight.placeholder=f.weight; weight.value=data.weight??'';
      for (const [i,control] of [checked,label,weight].entries()) control.setAttribute('aria-label',head.cells[[0,2,3][i]].textContent+' — '+f.label);
      return {f,row,checked,label,weight};
    });
    if (!fields.length) node(area,'p','В типах материалов пока нет публичных дополнительных полей.');
    function update() {
      area.hidden=mode.value==='inherit';
      for (const r of rows) {
        r.row.hidden=!!filter.value && types[Number(filter.value)-1]!==r.f.type_label;
        r.checked.disabled=mode.value==='all';
      }
    }
    mode.onchange=filter.onchange=update; update();
    return ()=>{
      if(mode.value==='inherit'){delete settings.group;return;}
      const values={...group.fields};
      for(const {f,checked,label,weight} of rows){
        delete values[f.id];
        if(checked.checked||!label.checked||weight.value!==''){
          values[f.id]={checked:checked.checked,label:label.checked,weight:weight.value===''?null:Number(weight.value)};
        }
      }
      settings.group={mode:mode.value,fields:values};
    };
  }
  function styleEditor(form,settings) {
    node(form,'p','Только для этого размещения. Пустые значения оставляют оформление темы. Для отступов можно указать четыре размера по часовой стрелке, начиная сверху.');
    const box = node(form,'div'); box.className='block-style-grid';
    const style = settings.style||{};
    const controls={};
    const lengths='(?:0|[0-9]{1,4}(?:[.][0-9]{1,3})?(?:px|em|rem|%))';
    const color='#[a-fA-F0-9]{6}';
    for (const [key,title,hint,rule] of [
      ['width','Ширина','100%',lengths+'|auto'],['max-width','Максимальная ширина','none',lengths+'|none'],
      ['text-align','Выравнивание',{left:'Слева',center:'По центру',right:'Справа',justify:'По ширине'}],
      ['font-family','Шрифт',{Georgia:'Georgia',Arial:'Arial',Verdana:'Verdana',Tahoma:'Tahoma',serif:'С засечками','sans-serif':'Без засечек'}],
      ['font-size','Размер шрифта','20px',lengths],['line-height','Межстрочный интервал','1.3','[1-3](?:[.][0-9]{1,2})?'],
      ['font-style','Начертание',{normal:'Прямое',italic:'Курсив'}],['font-weight','Насыщенность',{normal:'Обычная',bold:'Жирная'}],
      ['color','Цвет текста','#202020',color],['background-color','Фон','#ffffff или transparent',color+'|transparent'],
      ['margin','Внешние отступы','0 auto 16px', '(?:auto|'+lengths+')(?: (?:auto|'+lengths+')){0,3}'],
      ['padding','Внутренние отступы','10px 12px',lengths+'(?: '+lengths+'){0,3}'],
      ['border','Рамка','1px solid #cccccc или none','none|'+lengths+' (?:solid|dashed|dotted) '+color],
      ['border-radius','Скругление','4px',lengths],['class','CSS-класс без точки','definition','[a-zA-Z_][a-zA-Z0-9_\\-]{0,63}']
    ]){
      const lab=node(box,'label',title);
      const value=(key==='class'?settings.class:style[key])||'';
      if(typeof hint==='object') controls[key]=select(lab,{'':'По теме',...hint},value);
      else {
        const el=controls[key]=node(lab,'input');el.value=value;el.placeholder=hint;el.pattern=rule;el.title='Пример — '+hint;
        if(key.includes('color')){
          const picker=node(lab,'input');picker.type='color';picker.setAttribute('aria-label',title);
          if(value.startsWith('#')) picker.value=value;
          picker.oninput=()=>{el.value=picker.value;};
        }
      }
    }
    const reset=node(form,'button','Вернуть оформление темы'); reset.type='button';reset.className='secondary';
    reset.onclick=()=>Object.values(controls).forEach(el=>{el.value='';});
    node(form,'p','Для других правил укажите CSS-класс и добавьте его стили в «Оформление → Пользовательский CSS».');
    return ()=>{
      delete settings.style;delete settings.class;
      const style={};
      for(const [key,el] of Object.entries(controls)){
        if(!el.value) continue;
        if(key==='class') settings.class=el.value; else style[key]=el.value;
      }
      if(Object.keys(style).length) settings.style=style;
    };
  }
  for(const box of document.querySelectorAll('.block-options')){
    const input=box.querySelector('input');
    const settings={...JSON.parse(input.value)};
    function refresh(){
      const mode=settings.group?.mode;
      box.querySelector('small').textContent=[settings.class||settings.style?'Своё оформление':'',
        ({include:'Только отмеченные',exclude:'Кроме отмеченных',all:'Все поля'})[mode]].filter(Boolean).join(' · ');
    }
    const source = document.querySelector('[data-library-placement]');
    const groupButton = box.querySelector('[data-option="group"]');
    if(source && groupButton){
      const updateGroup = ()=>{
        const group=source.selectedOptions[0]?.dataset.group;
        groupButton.hidden=!group;
        groupButton.dataset.defaults=group||'{}';
      };
      source.addEventListener('change',()=>{delete settings.group;input.value=JSON.stringify(settings);updateGroup();refresh();});
      updateGroup();
    }
    refresh();
    for(const button of box.querySelectorAll('button')){
      button.onclick=()=>{
        dialog.replaceChildren();
        const form=node(dialog,'form');
        node(form,'h2',button.textContent);
        const apply=button.dataset.option==='group'?groupEditor(form,settings,button):styleEditor(form,settings);
        const actions=node(form,'div'); actions.className='form-actions';
        node(actions,'button','Применить');
        const cancel=node(actions,'button','Отмена'); cancel.type='button';cancel.className='secondary';
        cancel.onclick=()=>dialog.close();
        form.onsubmit=e=>{e.preventDefault();apply();input.value=JSON.stringify(settings);refresh();dialog.close();};
        node(form,'small','После применения сохраните основную форму.');
        dialog.showModal();
      };
    }
  }
})();
