(function(){
  const fa='۰۱۲۳۴۵۶۷۸۹';
  function digits(s){return s.replace(/[0-9]/g,c=>fa[c]);}
  function g2j(gy,gm,gd){var gdm=[0,31,59,90,120,151,181,212,243,273,304,334],jy=gy<=1600?0:979;gy-=gy<=1600?621:1600;var gy2=gm>2?gy+1:gy;var days=365*gy+Math.floor((gy2+3)/4)-Math.floor((gy2+99)/100)+Math.floor((gy2+399)/400)-80+gd+gdm[gm-1];jy+=33*Math.floor(days/12053);days%=12053;jy+=4*Math.floor(days/1461);days%=1461;if(days>365){jy+=Math.floor((days-1)/365);days=(days-1)%365;}var jm=days<186?1+Math.floor(days/31):7+Math.floor((days-186)/30);var jd=1+(days<186?days%31:(days-186)%30);return [jy,jm,jd];}
  function transform(s){return s.replace(/\b(20\d{2})-(\d{2})-(\d{2})\b/g,function(_,y,m,d){var j=g2j(+y,+m,+d);return digits(j[0]+'/'+String(j[1]).padStart(2,'0')+'/'+String(j[2]).padStart(2,'0'));}).replace(/\d+/g,digits);}
  function walk(n){if(n.nodeType===3){n.nodeValue=transform(n.nodeValue);return;} if(n.nodeType!==1||['SCRIPT','STYLE','INPUT','TEXTAREA'].includes(n.tagName))return; for(const c of n.childNodes)walk(c);}
  document.addEventListener('DOMContentLoaded',()=>{walk(document.body);});
})();

(function(){document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('table').forEach(function(table){if(table.dataset.noSearch==='1'||table.closest('.no-table-search'))return;var rows=table.querySelectorAll('tr');if(rows.length<2)return;var box=document.createElement('input');box.type='search';box.className='table-search';box.placeholder='جست‌وجو در این فهرست...';box.setAttribute('aria-label','جست‌وجو در این فهرست');var wrap=table.closest('.table-wrap')||table;wrap.parentNode.insertBefore(box,wrap);box.addEventListener('input',function(){var q=box.value.trim().toLocaleLowerCase();rows.forEach(function(row,i){if(i===0||row.classList.contains('service-detail-row')||row.classList.contains('row-expanded-details'))return;var detail=row.nextElementSibling,hasDetail=detail&&(detail.classList.contains('service-detail-row')||detail.classList.contains('row-expanded-details')),match=!q||(row.textContent+(hasDetail?detail.textContent:'')).toLocaleLowerCase().indexOf(q)>=0;row.style.display=match?'':'none';if(hasDetail)detail.style.display=match?'':'none';});});});});})();
(function(){document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('.service-details-toggle').forEach(function(button){function toggle(){var detail=document.getElementById(button.getAttribute('aria-controls'));if(!detail)return;detail.hidden=!detail.hidden;button.setAttribute('aria-expanded',String(!detail.hidden));}button.addEventListener('click',toggle);var row=button.closest('tr');if(row)row.addEventListener('click',function(event){if(event.target.closest('a,button,input,select,textarea,label,form'))return;toggle();});});});})();
(function(){document.addEventListener('DOMContentLoaded',function(){var mode=document.querySelector('select[name=sms_mode]'),method=document.querySelector('select[name=sms_method]'),modeHelp=document.querySelector('.sms-mode-help'),methodHelp=document.querySelector('.sms-method-help');var modes={off:'ارسال خودکار خاموش است.',preview:'در این حالت پیامکی ارسال نمی‌شود و یادآوری‌ها به شکل پیش‌نمایش ثبت می‌شوند.',test:'یادآوری‌های زمان‌بندی‌شده فقط به شماره مدیر آزمایش ارسال می‌شوند.',live:'پیامک‌های واجد شرایط به مخاطب مشتری ارسال می‌شوند.'},methods={normal:'ارسال از شماره فرستنده و با متن پیام انجام می‌شود.',pattern:'ارسال با الگوی تأییدشده است؛ ارسال زمان‌بندی‌شده با الگو هنوز کامل نیست.'};if(mode&&modeHelp){function updateMode(){modeHelp.textContent=modes[mode.value]||''}mode.addEventListener('change',updateMode);updateMode()}if(method&&methodHelp){function updateMethod(){methodHelp.textContent=methods[method.value]||''}method.addEventListener('change',updateMethod);updateMethod()}})})();

(function(){
  var faDigits = '۰۱۲۳۴۵۶۷۸۹';
  var monthNames = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];

  function toFa(s){
    return String(s).replace(/\d/g, function(d){ return faDigits[d]; });
  }

  function g2j(gy, gm, gd){
    var gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    var jy = gy <= 1600 ? 0 : 979;
    gy -= gy <= 1600 ? 621 : 1600;
    var gy2 = gm > 2 ? gy + 1 : gy;
    var days = 365 * gy + Math.floor((gy2 + 3) / 4) - Math.floor((gy2 + 99) / 100) + Math.floor((gy2 + 399) / 400) - 80 + gd + gdm[gm - 1];
    jy += 33 * Math.floor(days / 12053);
    days %= 12053;
    jy += 4 * Math.floor(days / 1461);
    days %= 1461;
    if (days > 365) {
      jy += Math.floor((days - 1) / 365);
      days = (days - 1) % 365;
    }
    var jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30);
    var jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
    return [jy, jm, jd];
  }

  function isLeapJalali(y){
    var gy = y + 621;
    var j1 = g2j(gy + 1, 3, 20);
    if (j1[0] === y && j1[1] === 12 && j1[2] === 30) return true;
    var j2 = g2j(gy + 1, 3, 19);
    return j2[0] === y && j2[1] === 12 && j2[2] === 30;
  }

  function mdays(y, m){
    if (m <= 6) return 31;
    if (m <= 11) return 30;
    return isLeapJalali(y) ? 30 : 29;
  }

  function gday(y, m, d){
    var br = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];
    var gy = y + 621, lj = -14, jp = br[0], jump = 0;
    for (var i = 1; i < br.length; i++) {
      var jm = br[i]; jump = jm - jp;
      if (y < jm) break;
      lj += Math.floor(jump / 33) * 8 + Math.floor((jump % 33) / 4);
      jp = jm;
    }
    var n = y - jp;
    lj += Math.floor(n / 33) * 8 + Math.floor((n % 33 + 3) / 4);
    if (jump % 33 === 4 && jump - n === 4) lj++;
    var lg = Math.floor(gy / 4) - Math.floor((Math.floor(gy / 100) + 1) * 3 / 4) - 150;
    var march = 20 + lj - lg;
    var day = m <= 6 ? (m - 1) * 31 + d - 1 : 186 + (m - 7) * 30 + d - 1;
    var dt = new Date(Date.UTC(gy, 2, march));
    dt.setUTCDate(dt.getUTCDate() + day);
    return dt.getUTCDay();
  }

  function parseJalali(str){
    if (!str) return null;
    var raw = String(str).trim();
    var en = raw.replace(/[۰-۹٠-٩]/g, function(d){
      var code = d.charCodeAt(0);
      return String(code >= 1776 ? code - 1776 : code - 1632);
    });
    var gm = en.match(/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/);
    if (gm) {
      var y = parseInt(gm[1], 10), m = parseInt(gm[2], 10), d = parseInt(gm[3], 10);
      if (y >= 1900 && y <= 2100 && m >= 1 && m <= 12 && d >= 1 && d <= 31) {
        var j = g2j(y, m, d);
        return { year: j[0], month: j[1], day: j[2] };
      } else if (y >= 1300 && y <= 1500 && m >= 1 && m <= 12 && d >= 1 && d <= 31) {
        return { year: y, month: m, day: d };
      }
    }
    return null;
  }

  function formatJalali(y, m, d){
    return toFa(y) + '/' + toFa(String(m).padStart(2, '0')) + '/' + toFa(String(d).padStart(2, '0'));
  }

  function initModernJalaliDatePicker(input){
    if (input.dataset.jalaliReady) return;
    input.dataset.jalaliReady = '1';

    var wrapper = document.createElement('div');
    wrapper.className = 'jalali-input-wrap';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    var toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'jalali-input-toggle';
    toggleBtn.tabIndex = -1;
    toggleBtn.setAttribute('aria-label', 'انتخاب تاریخ');
    toggleBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2" stroke-width="2"/><line x1="16" y1="2" x2="16" y2="6" stroke-width="2"/><line x1="8" y1="2" x2="8" y2="6" stroke-width="2"/><line x1="3" y1="10" x2="21" y2="10" stroke-width="2"/></svg>';
    wrapper.appendChild(toggleBtn);

    var popup = document.createElement('div');
    popup.className = 'jalali-picker-popup';
    popup.hidden = true;
    popup.setAttribute('dir', 'rtl');

    popup.innerHTML = [
      '<div class="jalali-picker-header">',
        '<div class="jalali-picker-stepper jalali-stepper-month">',
          '<button type="button" class="jalali-stepper-btn jalali-btn-plus" title="ماه بعد" aria-label="ماه بعد">+</button>',
          '<div class="jalali-stepper-label-wrap">',
            '<span class="jalali-stepper-label jalali-label-month"></span>',
            '<span class="jalali-stepper-arrow">▾</span>',
            '<select class="jalali-stepper-select jalali-select-month" aria-label="انتخاب ماه">',
              monthNames.map(function(name, idx){ return '<option value="' + (idx + 1) + '">' + name + '</option>'; }).join(''),
            '</select>',
          '</div>',
          '<button type="button" class="jalali-stepper-btn jalali-btn-minus" title="ماه قبل" aria-label="ماه قبل">-</button>',
        '</div>',
        '<div class="jalali-picker-stepper jalali-stepper-year">',
          '<button type="button" class="jalali-stepper-btn jalali-btn-plus" title="سال بعد" aria-label="سال بعد">+</button>',
          '<div class="jalali-stepper-label-wrap">',
            '<span class="jalali-stepper-label jalali-label-year"></span>',
            '<span class="jalali-stepper-arrow">▾</span>',
            '<select class="jalali-stepper-select jalali-select-year" aria-label="انتخاب سال"></select>',
          '</div>',
          '<button type="button" class="jalali-stepper-btn jalali-btn-minus" title="سال قبل" aria-label="سال قبل">-</button>',
        '</div>',
      '</div>',
      '<div class="jalali-picker-weekdays">',
        '<div class="jalali-weekday">ش</div>',
        '<div class="jalali-weekday">ی</div>',
        '<div class="jalali-weekday">د</div>',
        '<div class="jalali-weekday">س</div>',
        '<div class="jalali-weekday">چ</div>',
        '<div class="jalali-weekday">پ</div>',
        '<div class="jalali-weekday jalali-friday">ج</div>',
      '</div>',
      '<div class="jalali-picker-days"></div>',
      '<div class="jalali-picker-footer">',
        '<button type="button" class="jalali-footer-btn jalali-btn-today">امروز</button>',
        '<button type="button" class="jalali-footer-btn jalali-btn-clear">خالی</button>',
      '</div>'
    ].join('');

    wrapper.appendChild(popup);

    var monthPlus = popup.querySelector('.jalali-stepper-month .jalali-btn-plus');
    var monthMinus = popup.querySelector('.jalali-stepper-month .jalali-btn-minus');
    var monthLabel = popup.querySelector('.jalali-label-month');
    var monthSelect = popup.querySelector('.jalali-select-month');

    var yearPlus = popup.querySelector('.jalali-stepper-year .jalali-btn-plus');
    var yearMinus = popup.querySelector('.jalali-stepper-year .jalali-btn-minus');
    var yearLabel = popup.querySelector('.jalali-label-year');
    var yearSelect = popup.querySelector('.jalali-select-year');

    var daysGrid = popup.querySelector('.jalali-picker-days');
    var todayBtn = popup.querySelector('.jalali-btn-today');
    var clearBtn = popup.querySelector('.jalali-btn-clear');

    var yearOpts = '';
    for (var yr = 1300; yr <= 1420; yr++) {
      yearOpts += '<option value="' + yr + '">' + toFa(yr) + '</option>';
    }
    yearSelect.innerHTML = yearOpts;

    var nowDate = new Date();
    var todayJ = g2j(nowDate.getFullYear(), nowDate.getMonth() + 1, nowDate.getDate());
    var todayYear = todayJ[0], todayMonth = todayJ[1], todayDay = todayJ[2];

    var viewYear = todayYear;
    var viewMonth = todayMonth;

    function render(){
      monthLabel.textContent = monthNames[viewMonth - 1] || '';
      monthSelect.value = String(viewMonth);

      yearLabel.textContent = toFa(viewYear);
      yearSelect.value = String(viewYear);

      var sel = parseJalali(input.value);
      var startIndex = (gday(viewYear, viewMonth, 1) + 1) % 7;
      var currentDays = mdays(viewYear, viewMonth);

      var prevM = viewMonth === 1 ? 12 : viewMonth - 1;
      var prevY = viewMonth === 1 ? viewYear - 1 : viewYear;
      var prevDays = mdays(prevY, prevM);

      var nextM = viewMonth === 12 ? 1 : viewMonth + 1;
      var nextY = viewMonth === 12 ? viewYear + 1 : viewYear;

      var cellsHtml = '';

      for (var i = 0; i < startIndex; i++) {
        var dayNum = prevDays - startIndex + 1 + i;
        var isFriday = (i % 7 === 6);
        var cls = 'jalali-day other-month' + (isFriday ? ' jalali-friday-other' : '');
        cellsHtml += '<button type="button" class="' + cls + '" data-y="' + prevY + '" data-m="' + prevM + '" data-d="' + dayNum + '">' + toFa(dayNum) + '</button>';
      }

      for (var d = 1; d <= currentDays; d++) {
        var weekdayIdx = (startIndex + d - 1) % 7;
        var isFriday = (weekdayIdx === 6);
        var isSel = (sel && sel.year === viewYear && sel.month === viewMonth && sel.day === d);
        var isToday = (todayYear === viewYear && todayMonth === viewMonth && todayDay === d);

        var cls = 'jalali-day current-month';
        if (isFriday) cls += ' jalali-friday';
        if (isSel) cls += ' selected';
        if (isToday) cls += ' today';

        cellsHtml += '<button type="button" class="' + cls + '" data-y="' + viewYear + '" data-m="' + viewMonth + '" data-d="' + d + '">' + toFa(d) + '</button>';
      }

      var totalSoFar = startIndex + currentDays;
      var remaining = 42 - totalSoFar;
      for (var nd = 1; nd <= remaining; nd++) {
        var weekdayIdx = (totalSoFar + nd - 1) % 7;
        var isFriday = (weekdayIdx === 6);
        var cls = 'jalali-day other-month' + (isFriday ? ' jalali-friday-other' : '');
        cellsHtml += '<button type="button" class="' + cls + '" data-y="' + nextY + '" data-m="' + nextM + '" data-d="' + nd + '">' + toFa(nd) + '</button>';
      }

      daysGrid.innerHTML = cellsHtml;

      daysGrid.querySelectorAll('.jalali-day').forEach(function(btn){
        btn.addEventListener('click', function(e){
          e.stopPropagation();
          var y = parseInt(btn.getAttribute('data-y'), 10);
          var m = parseInt(btn.getAttribute('data-m'), 10);
          var d = parseInt(btn.getAttribute('data-d'), 10);
          setValueAndClose(formatJalali(y, m, d));
        });
      });
    }

    function setValueAndClose(val){
      input.value = val;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      closePopup();
    }

    function openPopup(){
      document.querySelectorAll('.jalali-picker-popup').forEach(function(p){
        if (p !== popup) p.hidden = true;
      });

      var parsed = parseJalali(input.value);
      if (parsed) {
        viewYear = parsed.year;
        viewMonth = parsed.month;
      } else {
        viewYear = todayYear;
        viewMonth = todayMonth;
      }

      popup.hidden = false;
      render();
    }

    function closePopup(){
      popup.hidden = true;
    }

    function togglePopup(e){
      if (e) e.stopPropagation();
      if (popup.hidden) {
        openPopup();
      } else {
        closePopup();
      }
    }

    input.addEventListener('click', togglePopup);
    toggleBtn.addEventListener('click', togglePopup);

    popup.addEventListener('click', function(e){
      e.stopPropagation();
    });

    monthPlus.addEventListener('click', function(e){
      e.stopPropagation();
      if (++viewMonth > 12) {
        viewMonth = 1;
        viewYear++;
      }
      render();
    });

    monthMinus.addEventListener('click', function(e){
      e.stopPropagation();
      if (--viewMonth < 1) {
        viewMonth = 12;
        viewYear--;
      }
      render();
    });

    monthSelect.addEventListener('change', function(e){
      viewMonth = parseInt(this.value, 10);
      render();
    });

    yearPlus.addEventListener('click', function(e){
      e.stopPropagation();
      viewYear++;
      render();
    });

    yearMinus.addEventListener('click', function(e){
      e.stopPropagation();
      viewYear--;
      render();
    });

    yearSelect.addEventListener('change', function(e){
      viewYear = parseInt(this.value, 10);
      render();
    });

    todayBtn.addEventListener('click', function(e){
      e.stopPropagation();
      setValueAndClose(formatJalali(todayYear, todayMonth, todayDay));
    });

    clearBtn.addEventListener('click', function(e){
      e.stopPropagation();
      setValueAndClose('');
    });
  }

  document.addEventListener('click', function(e){
    if (!e.target.closest('.jalali-input-wrap')) {
      document.querySelectorAll('.jalali-picker-popup').forEach(function(p){
        p.hidden = true;
      });
    }
  });

  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') {
      document.querySelectorAll('.jalali-picker-popup').forEach(function(p){
        p.hidden = true;
      });
    }
  });

  document.addEventListener('DOMContentLoaded', function(){
    var sel = 'input[data-jalali-calendar], input[name="start_date"], input[name="next_followup_date"], input[name="issue_date"], input[name="due_date"]';
    document.querySelectorAll(sel).forEach(initModernJalaliDatePicker);
  });
  window.initModernJalaliDatePicker = initModernJalaliDatePicker;
  window.parseJalali = parseJalali;
  window.formatJalali = formatJalali;

  // Auto-init on focus or click for dynamically added date pickers
  document.addEventListener('focusin', function(e){
    if (e.target && e.target.matches && e.target.matches('input[data-jalali-calendar], input[name="start_date"], input[name="next_followup_date"], input[name="milestone_date[]"], input[name="issue_date"], input[name="due_date"]')) {
      if (!e.target.dataset.jalaliReady) {
        initModernJalaliDatePicker(e.target);
      }
    }
  });

  // Ensure typed or pasted date numbers are always displayed in Persian digits
  document.addEventListener('input', function(e){
    var el = e.target;
    if (el && el.matches && el.matches('input[data-jalali-calendar], input[name="start_date"], input[name="next_followup_date"], input[name="issue_date"], input[name="due_date"], input[name="milestone_date[]"]')) {
      if (/[0-9]/.test(el.value)) {
        var pos = el.selectionStart;
        el.value = toFa(el.value);
        if (pos !== null) {
          try { el.setSelectionRange(pos, pos); } catch (_) {}
        }
      }
    }
  }, true);
})();

(function(){
  function applyTheme(){
    var saved=localStorage.getItem("crm-theme"),
        dark=saved? saved==="dark" : (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches);
    document.documentElement.classList.toggle("theme-dark",dark);
    document.documentElement.dataset.theme=dark?"dark":"light";
  }
  applyTheme();
  document.addEventListener("DOMContentLoaded",function(){
    applyTheme();
    document.querySelectorAll(".theme-toggle").forEach(function(btn){
      if(btn.dataset.bound) return;
      btn.dataset.bound="1";
      btn.addEventListener("click",function(){
        var isDark=document.documentElement.classList.toggle("theme-dark");
        localStorage.setItem("crm-theme",isDark?"dark":"light");
        applyTheme();
      });
    });
  });
})();

// Live Persian Numbers & Thousands Separator Formatter (supports static & dynamic rows)
(function(){
  var faDigits = '۰۱۲۳۴۵۶۷۸۹';
  function toFa(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[0-9]/g, function(d) {
      return faDigits[d] || d;
    });
  }

  function cleanAsciiDigits(value) {
    if (!value) return '';
    return String(value).replace(/[۰-۹٠-٩]/g, function(d) {
      var n = d.charCodeAt(0);
      return String(n >= 1776 ? n - 1776 : n - 1632);
    }).replace(/[^0-9]/g, '');
  }

  function isPriceField(el) {
    if (!el || !el.tagName || el.tagName !== 'INPUT') return false;
    if (el.hasAttribute('data-price-toman')) return true;
    if (el.classList.contains('item-price-input')) return true;
    var name = el.name || '';
    return ['price', 'item_price[]', 'milestone_amount[]', 'discount_toman', 'paid_amount', 'amount'].includes(name);
  }

  function isIntField(el) {
    if (!el || !el.tagName || el.tagName !== 'INPUT') return false;
    if (el.classList.contains('item-qty-input')) return true;
    var name = el.name || '';
    return ['duration_days', 'item_qty[]'].includes(name);
  }

  function formatPriceInput(input) {
    if (!input || input.readOnly || input.disabled) return;
    var raw = input.value;
    var pos = input.selectionStart;
    var digitsBefore = 0;
    if (pos !== null) {
      var beforeStr = raw.slice(0, pos);
      digitsBefore = cleanAsciiDigits(beforeStr).length;
    }
    var digits = cleanAsciiDigits(raw);
    if (!digits) {
      input.value = '';
      return;
    }
    var formattedEn = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    var formattedFa = toFa(formattedEn);
    input.value = formattedFa;

    if (pos !== null) {
      var newPos = 0;
      var count = 0;
      while (newPos < formattedFa.length && count < digitsBefore) {
        if (/[۰-۹]/.test(formattedFa[newPos])) count++;
        newPos++;
      }
      try { input.setSelectionRange(newPos, newPos); } catch (_) {}
    }
  }

  function formatIntInput(input) {
    if (!input || input.readOnly || input.disabled) return;
    var raw = input.value;
    var pos = input.selectionStart;
    var digitsBefore = 0;
    if (pos !== null) {
      digitsBefore = cleanAsciiDigits(raw.slice(0, pos)).length;
    }
    var digits = cleanAsciiDigits(raw);
    if (!digits) {
      input.value = '';
      return;
    }
    var faVal = toFa(digits);
    input.value = faVal;

    if (pos !== null) {
      var newPos = 0;
      var count = 0;
      while (newPos < faVal.length && count < digitsBefore) {
        if (/[۰-۹]/.test(faVal[newPos])) count++;
        newPos++;
      }
      try { input.setSelectionRange(newPos, newPos); } catch (_) {}
    }
  }

  document.addEventListener('input', function(e) {
    var target = e.target;
    if (!target) return;
    if (isPriceField(target)) {
      formatPriceInput(target);
    } else if (isIntField(target)) {
      formatIntInput(target);
    }
  }, true);

  function initExistingInputs() {
    document.querySelectorAll('input').forEach(function(inp) {
      if (isPriceField(inp)) {
        formatPriceInput(inp);
      } else if (isIntField(inp)) {
        formatIntInput(inp);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initExistingInputs);
  } else {
    initExistingInputs();
  }

  window.formatPriceInput = formatPriceInput;
  window.formatIntInput = formatIntInput;
  window.toFaDigits = toFa;
})();

(function(){document.addEventListener('DOMContentLoaded',function(){var category=document.querySelector('[data-service-category]'),type=document.querySelector('[data-service-type]');if(!category||!type)return;var options=Array.from(type.options).slice(1);function update(){type.value='';type.options[0].textContent=category.value?'انتخاب نوع خدمت':'ابتدا دسته را انتخاب کنید';type.disabled=!category.value;options.forEach(function(option){var available=option.dataset.category===category.value;option.hidden=!available;option.disabled=!available})}category.addEventListener('change',update);update()})})();

(function(){
  var faDigits='۰۱۲۳۴۵۶۷۸۹';
  function toFa(n){return String(n).replace(/[0-9]/g,function(d){return faDigits[d];});}
  function cleanDigits(s){
    if(!s)return '';
    return String(s).replace(/[۰-۹٠-٩]/g,function(d){
      var code=d.charCodeAt(0);
      return String(code>=1776?code-1776:code-1632);
    }).replace(/[^0-9]/g,'');
  }

  function initMobileValidation(input){
    if(input.dataset.mobileValidated)return;
    input.dataset.mobileValidated='1';

    var parent=input.parentElement;
    var hint=parent?parent.querySelector('.mobile-hint'):null;
    if(!hint){
      hint=document.createElement('small');
      hint.className='mobile-hint';
      hint.setAttribute('aria-live','polite');
      input.insertAdjacentElement('afterend',hint);
    }

    function validate(showEmptyError){
      var raw=input.value.trim();
      var digits=cleanDigits(raw);
      var isReq=input.required||input.hasAttribute('required');

      if(!raw){
        if(showEmptyError&&isReq){
          hint.textContent='شماره موبایل الزامی است.';
          hint.className='mobile-hint mobile-error';
          input.classList.add('input-invalid');
          input.classList.remove('input-valid');
          return false;
        }
        hint.textContent='';
        hint.className='mobile-hint';
        input.classList.remove('input-invalid','input-valid');
        return true;
      }

      var len=digits.length;
      if(len<11){
        hint.textContent='⚠️ شماره موبایل باید ۱۱ رقم باشد (تعداد رقم فعلی: '+toFa(len)+' رقم)';
        hint.className='mobile-hint mobile-error';
        input.classList.add('input-invalid');
        input.classList.remove('input-valid');
        return false;
      }else if(len>11){
        hint.textContent='⚠️ شماره موبایل نباید بیش از ۱۱ رقم باشد (تعداد رقم فعلی: '+toFa(len)+' رقم)';
        hint.className='mobile-hint mobile-error';
        input.classList.add('input-invalid');
        input.classList.remove('input-valid');
        return false;
      }else{
        if(digits.substr(0,2)!=='09'){
          hint.textContent='⚠️ شماره موبایل نامعتبر است؛ باید با ۰۹ شروع شود.';
          hint.className='mobile-hint mobile-error';
          input.classList.add('input-invalid');
          input.classList.remove('input-valid');
          return false;
        }
        hint.textContent='✓ شماره موبایل معتبر است (۱۱ رقم)';
        hint.className='mobile-hint mobile-ok';
        input.classList.remove('input-invalid');
        input.classList.add('input-valid');
        return true;
      }
    }

    input.addEventListener('input',function(){validate(false);});
    input.addEventListener('blur',function(){validate(true);});
    if(input.value.trim())validate(false);

    var form=input.closest('form');
    if(form){
      form.addEventListener('submit',function(e){
        var ok=validate(true);
        if(!ok){
          e.preventDefault();
          input.focus();
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded',function(){
    var selector='input[name="mobile"], input[name="sms_admin_mobile"], input[inputmode="tel"], input[data-mobile]';
    document.querySelectorAll(selector).forEach(initMobileValidation);
  });
})();

(function(){
  var roleDescriptions={
    manager:'<strong>دسترسی‌ها و امکانات مدیر اجرایی:</strong><br>• ثبت، ویرایش و مدیریت کامل مشتریان و مخاطبان<br>• ثبت، تمدید، ویرایش و بایگانی خدمات و انواع خدمت<br>• ثبت و مدیریت پیگیری‌ها و نظارت بر کارتابل تمام کاربران در داشبورد<br>• دسترسی به گزارش پیامک‌ها و پردازش زنده یادآوری‌ها<br><span style="color:#b91c1c;font-weight:600">✕ فاقد دسترسی:</span> تعریف کاربر جدید و تغییر تنظیمات وب‌سرویس ملی‌پیامک (مختص مالک سیستم)',
    staff:'<strong>دسترسی‌ها و امکانات کارشناس:</strong><br>• ثبت و ویرایش مشتریان و مخاطبان مرتبط<br>• ثبت خدمت جدید و تمدید دوره‌های خدمات مشتریان<br>• ثبت نتایج پیگیری‌ها و علامت‌زدن اقدامات انجام‌شده<br>• کارتابل اختصاصی در داشبورد جهت مشاهده پیگیری‌های تعیین‌شده برای خود<br>• مشاهده گزارش پیامک‌ها و استعلام وضعیت تحویل به گوشی مخاطب<br><span style="color:#b91c1c;font-weight:600">✕ فاقد دسترسی:</span> تنظیمات سامانه، حذف کلی مشتری و مدیریت کاربران',
    viewer:'<strong>دسترسی‌ها و امکانات مشاهده‌گر:</strong><br>• دسترسی صرفاً خواندنی (Read-only) به داشبورد، سوابق مشتریان، خدمات و پیگیری‌ها<br><span style="color:#b91c1c;font-weight:600">✕ فاقد دسترسی:</span> هرگونه ثبت، ویرایش، تمدید، حذف یا تغییر در اطلاعات سامانه'
  };

  function updateRoleInfo(select){
    var parent=select.closest('label')||select.parentElement;
    var form=select.closest('form');
    var box=form?form.querySelector('.role-info-box'):null;
    if(!box&&parent){
      box=document.createElement('div');
      box.className='role-info-box';
      parent.insertAdjacentElement('afterend',box);
    }
    if(!box)return;
    var val=select.value;
    var text=roleDescriptions[val]||'';
    box.innerHTML=text;
    box.style.display=text?'block':'none';
  }

  document.addEventListener('DOMContentLoaded',function(){
    document.querySelectorAll('select[name="role"]').forEach(function(select){
      select.addEventListener('change',function(){updateRoleInfo(select);});
      updateRoleInfo(select);
    });
  });
})();

// Action Dropdowns Helper (Always opens DOWNWARDS, stays on top, never clipped, zero extra space needed)
(function(){
  function positionDropdown(details) {
    if (!details || !details.open) return;
    var menu = details.querySelector('.action-dropdown-menu');
    var summary = details.querySelector('summary') || details;
    if (!menu || !summary) return;

    var rect = summary.getBoundingClientRect();
    var menuWidth = Math.max(140, rect.width);
    var left = rect.left;

    if (left + menuWidth > window.innerWidth - 10) {
      left = window.innerWidth - menuWidth - 10;
    }
    if (left < 10) {
      left = 10;
    }

    var top = rect.bottom + 4;

    menu.style.setProperty('position', 'fixed', 'important');
    menu.style.setProperty('top', top + 'px', 'important');
    menu.style.setProperty('left', left + 'px', 'important');
    menu.style.setProperty('z-index', '999999', 'important');
    menu.style.setProperty('min-width', menuWidth + 'px', 'important');
  }

  function resetDropdown(details) {
    if (!details) return;
    var menu = details.querySelector('.action-dropdown-menu');
    if (menu) {
      menu.style.removeProperty('position');
      menu.style.removeProperty('top');
      menu.style.removeProperty('left');
      menu.style.removeProperty('z-index');
      menu.style.removeProperty('min-width');
    }
  }

  function updateOpenDropdowns() {
    document.querySelectorAll('details.action-dropdown[open]').forEach(positionDropdown);
  }

  // Close any open dropdowns when clicking outside
  document.addEventListener('click', function(e) {
    if (!e.target.closest('details.action-dropdown')) {
      document.querySelectorAll('details.action-dropdown[open]').forEach(function(d) {
        d.removeAttribute('open');
        resetDropdown(d);
        var tr = d.closest('tr');
        if (tr) tr.classList.remove('has-open-dropdown');
        var td = d.closest('td');
        if (td) td.classList.remove('has-open-dropdown');
      });
    }
  });

  // Keep dropdown menu pinned smoothly to the button on scroll or resize
  window.addEventListener('scroll', updateOpenDropdowns, { passive: true, capture: true });
  window.addEventListener('resize', updateOpenDropdowns, { passive: true });

  // When a dropdown is toggled: close other open dropdowns, position the active one, and elevate row
  document.addEventListener('toggle', function(e) {
    if (e.target && e.target.matches && e.target.matches('details.action-dropdown')) {
      var tr = e.target.closest('tr');
      var td = e.target.closest('td');
      if (e.target.open) {
        document.querySelectorAll('details.action-dropdown[open]').forEach(function(other) {
          if (other !== e.target) {
            other.removeAttribute('open');
            resetDropdown(other);
            var otr = other.closest('tr');
            if (otr) otr.classList.remove('has-open-dropdown');
            var otd = other.closest('td');
            if (otd) otd.classList.remove('has-open-dropdown');
          }
        });
        if (tr) tr.classList.add('has-open-dropdown');
        if (td) td.classList.add('has-open-dropdown');
        positionDropdown(e.target);
      } else {
        if (tr) tr.classList.remove('has-open-dropdown');
        if (td) td.classList.remove('has-open-dropdown');
        resetDropdown(e.target);
      }
    }
  }, true);
})();

// Dashboard Followups User Switcher (Seamless AJAX reload without page jumping or scrolling)
(function(){
  document.addEventListener('change', function(e) {
    var select = e.target.closest('.dashboard-followup-user-select');
    if (!select) return;

    e.preventDefault();
    e.stopPropagation();

    var card = document.getElementById('dashboard-followups');
    if (!card) return;

    var val = select.value;
    var targetUrl = '?followup_user=' + encodeURIComponent(val);

    card.style.opacity = '0.35';
    card.style.transition = 'opacity 0.15s ease';

    fetch(targetUrl)
      .then(function(res) { return res.text(); })
      .then(function(html) {
        var parser = new DOMParser();
        var doc = parser.parseFromString(html, 'text/html');
        var newCard = doc.getElementById('dashboard-followups');
        if (newCard) {
          card.innerHTML = newCard.innerHTML;
          card.style.opacity = '1';
          if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', targetUrl);
          }
          if (typeof window.initForms === 'function') {
            window.initForms();
          }
        } else {
          card.style.opacity = '1';
        }
      })
      .catch(function(err) {
        card.style.opacity = '1';
        console.error('Followups switch error:', err);
      });
  });
})();

// Expandable Table Rows Helper (click row to show/hide detail row)
(function(){
  document.addEventListener('click', function(e) {
    var row = e.target.closest('tr.expandable-row');
    if (!row) return;

    // Ignore clicks on interactive elements
    if (e.target.closest('a, button, input, select, textarea, details, summary, label, form, .btn-action-trigger, .action-dropdown')) {
      return;
    }

    var targetId = row.getAttribute('data-expand-target');
    var detailRow = targetId ? document.querySelector(targetId) : row.nextElementSibling;
    if (!detailRow || !detailRow.classList.contains('row-expanded-details')) return;

    var isHidden = detailRow.hasAttribute('hidden') || detailRow.style.display === 'none';
    if (isHidden) {
      detailRow.removeAttribute('hidden');
      detailRow.style.display = '';
      row.classList.add('is-expanded');
    } else {
      detailRow.setAttribute('hidden', '');
      detailRow.style.display = 'none';
      row.classList.remove('is-expanded');
    }
  });
})();

// Global Form State & Button Disable Manager (Disables button until form has required/changed data)
(function(){
  function setupFormValidation(form) {
    if (form.method.toLowerCase() === 'get' || 
        form.classList.contains('action-menu-form') || 
        form.classList.contains('inline-form') || 
        form.dataset.noAutoValidate === '1') {
      return;
    }

    var submitBtn = form.querySelector('button[type=submit], button:not([type]), input[type=submit]');
    if (!submitBtn) return;

    var inputs = Array.from(form.querySelectorAll('input:not([type=hidden]):not([type=submit]), select, textarea'));
    if (inputs.length === 0) return;

    var isEditForm = form.action.indexOf('update') !== -1 || 
                     form.action.indexOf('edit') !== -1 || 
                     form.action.indexOf('save') !== -1 || 
                     form.action.indexOf('settings') !== -1 || 
                     form.querySelector('input[name=id]') !== null;

    var initialMap = new Map();
    var hasPreExistingRequiredValues = false;
    inputs.forEach(function(inp) {
      var val = (inp.type === 'checkbox' || inp.type === 'radio') ? inp.checked : inp.value;
      initialMap.set(inp, val);
      if (inp.required && typeof val === 'string' && val.trim() !== '') {
        hasPreExistingRequiredValues = true;
      }
    });

    if (hasPreExistingRequiredValues && !isEditForm && form.action.indexOf('create') === -1) {
      isEditForm = true;
    }

    function evaluate() {
      var allRequiredValid = true;
      var hasChanged = false;
      var hasAnyData = false;

      inputs.forEach(function(inp) {
        var curr = (inp.type === 'checkbox' || inp.type === 'radio') ? inp.checked : inp.value;
        var orig = initialMap.get(inp);

        if (inp.required) {
          if (inp.type === 'checkbox' || inp.type === 'radio') {
            if (!inp.checked) allRequiredValid = false;
          } else if (typeof curr === 'string' && curr.trim() === '') {
            allRequiredValid = false;
          }
        }

        if (curr !== orig) {
          hasChanged = true;
        }

        if (typeof curr === 'string' && curr.trim() !== '') {
          hasAnyData = true;
        } else if (typeof curr === 'boolean' && curr) {
          hasAnyData = true;
        }
      });

      if (isEditForm) {
        submitBtn.disabled = !(allRequiredValid && hasChanged);
      } else {
        submitBtn.disabled = !(allRequiredValid && hasAnyData);
      }
    }

    form.addEventListener('input', evaluate);
    form.addEventListener('change', evaluate);
    evaluate();
  }

  function initForms() {
    document.querySelectorAll('form').forEach(setupFormValidation);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initForms);
  } else {
    initForms();
  }
  window.initForms = initForms;
})();

// Universal Persian/Arabic Digits Normalizer on Form Submit (ensures ASCII storage in DB)
(function(){
  var faArDigits = {
    '۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9',
    '٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'
  };
  function toAsciiDigits(str) {
    if (!str) return str;
    return String(str).replace(/[۰-۹٠-٩]/g, function(d) {
      return faArDigits[d] || d;
    });
  }

  document.addEventListener('submit', function(e) {
    var form = e.target;
    if (!form || !form.elements) return;
    Array.from(form.elements).forEach(function(el) {
      if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
        var isNumeric = el.type === 'number' || 
                        el.inputMode === 'numeric' || 
                        el.inputMode === 'tel' || 
                        el.hasAttribute('data-price-toman') || 
                        el.hasAttribute('data-jalali-calendar') || 
                        el.classList.contains('item-price-input') ||
                        el.classList.contains('item-qty-input') ||
                        ['mobile', 'price', 'duration_days', 'tracking_code', 'customer_id', 'service_type_id', 'service_id', 'discount_toman', 'paid_amount', 'amount', 'item_price[]', 'item_qty[]', 'milestone_amount[]'].includes(el.name);
        if (isNumeric && typeof el.value === 'string') {
          el.value = toAsciiDigits(el.value);
        }
      }
    });
  }, true);

  window.toAsciiDigits = toAsciiDigits;
})();
