// WAAI Subscribers: receives newsletter sign-ups and unsubscribes from the website (subscribe.php).
// Setup: open the "WAAI Subscribers" Google Sheet > Extensions > Apps Script, paste this file, Save,
// (it always writes to the sheet below by its id, so it works wherever the script lives),
// then Deploy > New deployment > Web app (Execute as: Me, Who has access: Anyone).
// Put the Web app URL into the GitHub secret SUBSCRIBE_SHEET_URL (or send it to Claude).
// One row per email: subscribing again re-activates the same row, never duplicates it.

const HEADERS = ['Дата підписки', 'Пошта', "Ім'я", 'Мова', 'Статус', 'Згода', 'Сторінка', 'Дата відписки', 'Нотатки'];
const ACTIVE = 'Підписаний', OFF = 'Відписався';
const SHEET_ID = '15gXp-0m5Rd-h4tHu4VD7Nbr3EKHcyAVP0E5FPjzbnVE'; // WAAI Subscribers

function sheet_() {
  const sh = SpreadsheetApp.openById(SHEET_ID).getSheets()[0];
  if (sh.getLastRow() === 0) {
    sh.appendRow(HEADERS);
    sh.getRange(1, 1, 1, HEADERS.length).setFontWeight('bold');
    sh.setFrozenRows(1);
  }
  return sh;
}

// Row number (1-based) of an email, or 0
function find_(sh, email) {
  const n = sh.getLastRow() - 1;
  if (n < 1) return 0;
  const col = sh.getRange(2, 2, n, 1).getValues();
  for (let i = 0; i < n; i++) if (String(col[i][0]).trim().toLowerCase() === email) return i + 2;
  return 0;
}

function out_(o) { return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON); }

function doPost(e) {
  const lock = LockService.getScriptLock();
  try {
    lock.waitLock(10000);
    const d = JSON.parse(e.postData.contents);
    const clip = (v, n) => String(v || '').slice(0, n);
    const email = clip(d.email, 200).trim().toLowerCase();
    if (!/^\S+@\S+\.\S+$/.test(email)) throw new Error('email');
    const sh = sheet_();
    const row = find_(sh, email);
    if (d.action === 'unsubscribe') {
      if (row) sh.getRange(row, 5).setValue(OFF), sh.getRange(row, 8).setValue(new Date());
      return out_({ ok: true });
    }
    if (d.action !== 'subscribe') throw new Error('action');
    const vals = [new Date(), email, clip(d.name, 120), clip(d.lang, 5), ACTIVE, clip(d.consent, 100), clip(d.source, 100), ''];
    if (row) sh.getRange(row, 1, 1, vals.length).setValues([vals]);
    else sh.appendRow(vals.concat(['']));
    return out_({ ok: true });
  } catch (err) {
    return out_({ ok: false, error: String(err) });
  } finally {
    lock.releaseLock();
  }
}

// Opening the web app URL in a browser shows whether it can reach the sheet.
function doGet() {
  try { return out_({ ok: true, sheet: sheet_().getParent().getName(), rows: sheet_().getLastRow() - 1 }); }
  catch (err) { return out_({ ok: false, error: String(err) }); }
}

// Run once from the editor (select "setup" and press Run) to add the header row and grant access.
function setup() { sheet_(); }
