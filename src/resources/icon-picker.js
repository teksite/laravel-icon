import outlineJson from './outline.json' with { type: "json" };
import solidJson from './solid.json' with { type: "json" };

const SVG_NS = "http://www.w3.org/2000/svg";
const ICON_SELECTOR = "i.tkicon";
const MAX_MARKUP_LENGTH = 32768;
const MAX_DEPTH = 16;
const DEFAULT_SIZE = "24";
const DEFAULT_ATTRIBUTES = [
  ["viewBox", "0 0 24 24"],
  ["stroke-width", "1"],
  ["stroke-linecap", "round"],
  ["stroke-linejoin", "round"]
];
const ICON_SETS = {
  outline: outlineJson,
  solid: solidJson
};
const words = (list) => new Set(list.split(" "));
const ALLOWED_TAGS = words(
  "path circle ellipse rect line polyline polygon g defs clipPath mask linearGradient radialGradient stop"
);
const ALLOWED_ATTRIBUTES = words(
  "d cx cy r rx ry x y x1 y1 x2 y2 width height points style transform id class fill fill-rule fill-opacity clip-rule clip-path mask stroke stroke-width stroke-linecap stroke-linejoin stroke-miterlimit stroke-dasharray stroke-dashoffset stroke-opacity vector-effect opacity offset stop-color stop-opacity gradientUnits gradientTransform fx fy clipPathUnits maskUnits"
);
const SAFE_VALUE = /^[A-Za-z0-9\s.,\-+#()%_]*$/;
const FUNCTION_CALL = /([A-Za-z]*)\(([^)]*)\)?/g;
const ALLOWED_FUNCTION = /^(?:matrix|translate|scale|rotate|skew[XY]|rgba?|hsla?)$/;
const LOCAL_REFERENCE = /^#[A-Za-z0-9_-]+$/;
const templateCache = /* @__PURE__ */ new Map();
let parser;
function iconSetter(customList = null) {
  const icons = document.querySelectorAll(ICON_SELECTOR);
  for (const icon of icons) {
    replaceIcon(icon, customList);
  }
}
function replaceIcon(icon, customList) {
  const name = icon.dataset.icon;
  if (!name) {
    console.warn("Missing data-icon/icon attribute");
    return;
  }
  const type = icon.dataset.type === "solid" ? "solid" : "outline";
  const markup = lookup(customList, name) || lookup(ICON_SETS[type], name);
  if (!markup) {
    console.warn(`Icon "${name}" not found`);
    return;
  }
  const template = getTemplate(markup);
  if (template === null) {
    console.warn(`Icon "${name}" was rejected because it contains unsupported markup`);
    return;
  }
  try {
    icon.replaceWith(createSvg(icon, name, template));
  } catch (error) {
    console.error(`Failed to replace icon "${name}":`, error);
  }
}
function lookup(list, name) {
  if (!list || !Object.hasOwn(list, name)) return void 0;
  const value = list[name];
  return typeof value === "string" && value.length <= MAX_MARKUP_LENGTH ? value : void 0;
}
function getTemplate(markup) {
  const cached = templateCache.get(markup);
  if (cached !== void 0) return cached;
  const template = buildTemplate(markup);
  templateCache.set(markup, template);
  return template;
}
function buildTemplate(markup) {
  parser ??= new DOMParser();
  const parsed = parser.parseFromString(`<svg xmlns="${SVG_NS}">${markup}</svg>`, "image/svg+xml");
  const root = parsed.documentElement;
  if (root.localName !== "svg" || parsed.getElementsByTagName("parsererror").length > 0) return null;
  const fragment = document.createDocumentFragment();
  return copyChildren(root, fragment, 0) ? fragment : null;
}
function isSafeValue(value) {
  if (!SAFE_VALUE.test(value)) return false;
  for (const [, fn = "", arg = ""] of value.matchAll(FUNCTION_CALL)) {
    if (fn === "url" ? !LOCAL_REFERENCE.test(arg.trim()) : !ALLOWED_FUNCTION.test(fn)) return false;
  }
  return true;
}
function isBlankText(node) {
  return node.nodeType === Node.TEXT_NODE && (node.nodeValue ?? "").trim() === "";
}
function copyChildren(from, to, depth) {
  if (depth > MAX_DEPTH) return false;
  for (const child of from.childNodes) {
    if (isBlankText(child)) continue;
    if (child.nodeType !== Node.ELEMENT_NODE) return false;
    const copy = cloneSafe(child, depth);
    if (copy === null) return false;
    to.appendChild(copy);
  }
  return true;
}
function cloneSafe(source, depth) {
  if (!ALLOWED_TAGS.has(source.localName) || source.namespaceURI !== SVG_NS) return null;
  const copy = document.createElementNS(SVG_NS, source.localName);
  for (const { name, value } of source.attributes) {
    if (!ALLOWED_ATTRIBUTES.has(name) || !isSafeValue(value)) return null;
    copy.setAttribute(name, value);
  }
  return copyChildren(source, copy, depth + 1) ? copy : null;
}
function createSvg(original, iconName, template) {
  const svg = document.createElementNS(SVG_NS, "svg");
  copyAttributes(original, svg, iconName);
  svg.append(template.cloneNode(true));
  return svg;
}
function setDefault(element, name, value) {
  if (!element.hasAttribute(name)) element.setAttribute(name, value);
}
function copyAttributes(original, svg, iconName) {
  for (const { name, value } of original.attributes) {
    if (name === "data-icon" || name === "data-type" || name.startsWith("on")) continue;
    try {
      svg.setAttribute(name, value);
    } catch {
    }
  }
  const size = original.getAttribute("size") ?? DEFAULT_SIZE;
  setDefault(svg, "width", size);
  setDefault(svg, "height", size);
  for (const [name, value] of DEFAULT_ATTRIBUTES) {
    setDefault(svg, name, value);
  }
  svg.classList.add(iconName);
}

export { iconSetter as default };
