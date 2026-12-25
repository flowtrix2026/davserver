"use strict";
// Rechtsklick (am Touchgeraet langes Druecken) auf einen Tag oeffnet "Neuer Termin".
// Auf Links und Terminen bleibt das normale Browsermenue erhalten.
document.addEventListener("contextmenu", (event) => {
  const day = event.target.closest("[data-new]");
  if (!day || event.target.closest("a")) return;
  event.preventDefault();
  location.assign("/?p=event&d=" + encodeURIComponent(day.dataset.new));
});

// Termine im Monat mit der Maus auf einen anderen Tag ziehen.
let dragged = null;
document.addEventListener("dragstart", (event) => {
  const chip = event.target.closest("[data-etag]");
  if (!chip) return;
  dragged = { ...chip.dataset, from: chip.closest("[data-day]").dataset.day };
  event.dataTransfer.effectAllowed = "move";
  event.dataTransfer.setData("text/plain", chip.textContent.trim());
});
document.addEventListener("dragend", () => { dragged = null; });
document.addEventListener("dragover", (event) => {
  if (dragged && event.target.closest("[data-day]")) event.preventDefault();
});
document.addEventListener("drop", (event) => {
  const day = event.target.closest("[data-day]");
  if (!dragged || !day) return;
  event.preventDefault();
  if (day.dataset.day === dragged.from) return;
  const form = document.createElement("form");
  form.method = "post";
  form.action = "/?p=move";
  const fields = { ...dragged, to: day.dataset.day, csrf: day.closest("[data-csrf]").dataset.csrf };
  for (const [name, value] of Object.entries(fields)) {
    const input = document.createElement("input");
    input.type = "hidden";
    input.name = name;
    input.value = value;
    form.append(input);
  }
  document.body.append(form);
  form.submit();
});

// Zeitraster beim Oeffnen auf 7 Uhr stellen (12 px je Viertelstunde).
const scroller = document.querySelector("[data-scroll]");
if (scroller) scroller.scrollTop = 7 * 48;

// Adressen beim Einladen aus dem Adressbuch vorschlagen; gesucht wird in Name und Adresse.
const contacts = [...document.querySelectorAll("#kontakte option")].map((o) => ({ email: o.value, name: o.textContent }));
for (const input of contacts.length ? document.querySelectorAll("[data-suggest]") : []) {
  const list = document.createElement("div");
  list.className = "suggestions";
  list.hidden = true;
  input.closest(".suggest").append(list);
  let active = -1;
  const close = () => { list.hidden = true; list.textContent = ""; active = -1; };
  const take = (email) => {
    const before = input.value.slice(0, Math.max(input.value.lastIndexOf(","), input.value.lastIndexOf(";")) + 1);
    input.value = (before ? before + " " : "") + email + ", ";
    close();
    input.focus();
  };
  input.addEventListener("input", () => {
    close();
    const word = input.value.split(/[,;]/).pop().trim().toLowerCase();
    if (!word) return;
    const hits = contacts.filter((c) => (c.name + " " + c.email).toLowerCase().includes(word)).slice(0, 8);
    for (const c of hits) {
      const button = document.createElement("button");
      button.type = "button";
      button.textContent = c.name ? c.name + " – " + c.email : c.email;
      button.addEventListener("mousedown", (event) => event.preventDefault());
      button.addEventListener("click", () => take(c.email));
      list.append(button);
    }
    list.hidden = !hits.length;
  });
  input.addEventListener("keydown", (event) => {
    if (list.hidden) return;
    const items = list.children;
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      active = (active + (event.key === "ArrowDown" ? 1 : items.length - (active < 0 ? 0 : 1))) % items.length;
      [...items].forEach((item, i) => item.classList.toggle("active", i === active));
    } else if (event.key === "Enter" && active >= 0) {
      items[active].click();
    } else if (event.key === "Escape") {
      close();
    } else return;
    event.preventDefault();
  });
  input.addEventListener("blur", () => setTimeout(close, 150));
}
