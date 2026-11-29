<script setup lang="ts">
interface OrbitCard {
  title: string;
  short: string;
  sub: string;
  query: string;
  image: string;
  glow: string;
  accent: string;
}

const router = useRouter();

const cards: OrbitCard[] = [
  {
    title: 'Mobile Legends',
    short: 'MLBB',
    sub: 'Diamonds',
    query: 'mobile legend',
    image: '/orbit/mlbb.jpg',
    glow: '#3B82F6',
    accent: '#93C5FD',
  },
  {
    title: 'DANA',
    short: 'DANA',
    sub: 'E-Wallet',
    query: 'dana',
    image: '/orbit/dana.jpg',
    glow: '#0EA5E9',
    accent: '#7DD3FC',
  },
  {
    title: 'Free Fire',
    short: 'FF',
    sub: 'Top-Up DM',
    query: 'free fire',
    image: '/orbit/freefire.jpg',
    glow: '#F97316',
    accent: '#FDBA74',
  },
  {
    title: 'Token PLN',
    short: 'PLN',
    sub: 'Listrik',
    query: 'pln',
    image: '/orbit/pln.jpg',
    glow: '#06B6D4',
    accent: '#67E8F9',
  },
  {
    title: 'PUBG Mobile',
    short: 'PUBG',
    sub: 'UC Instan',
    query: 'pubg',
    image: '/orbit/pubg.jpg',
    glow: '#EAB308',
    accent: '#FDE047',
  },
  {
    title: 'GoPay',
    short: 'GOPAY',
    sub: 'Saldo',
    query: 'gopay',
    image: '/orbit/gopay.jpg',
    glow: '#0284C7',
    accent: '#7DD3FC',
  },
  {
    title: 'Telkomsel',
    short: 'PULSA',
    sub: 'Pulsa & Data',
    query: 'telkomsel',
    image: '/orbit/telkomsel.jpg',
    glow: '#EF4444',
    accent: '#FCA5A5',
  },
  {
    title: 'Genshin Impact',
    short: 'GENSHIN',
    sub: 'Genesis',
    query: 'genshin',
    image: '/orbit/genshin.jpg',
    glow: '#6366F1',
    accent: '#A5B4FC',
  },
  {
    title: 'OVO',
    short: 'OVO',
    sub: 'E-Money',
    query: 'ovo',
    image: '/orbit/ovo.jpg',
    glow: '#8B5CF6',
    accent: '#C4B5FD',
  },
  {
    title: 'Roblox',
    short: 'ROBUX',
    sub: 'Voucher',
    query: 'roblox',
    image: '/orbit/roblox.jpg',
    glow: '#94A3B8',
    accent: '#E2E8F0',
  },
];

const stageRef = ref<HTMLElement | null>(null);
const backCanvasRef = ref<HTMLCanvasElement | null>(null);
const frontCanvasRef = ref<HTMLCanvasElement | null>(null);
const activeIndex = ref(0);
const headTransform = ref('translateX(0px) rotate(0deg)');

let rafId = 0;
let rotation = 0;
let isDragging = false;
let dragMoved = false;
let startX = 0;
let startY = 0;
let lastX = 0;
let startScrollY = 0;
let downAt = 0;

const activeCard = computed(() => cards[activeIndex.value] ?? cards[0]);

function onPointerDown(e: PointerEvent) {
  isDragging = true;
  dragMoved = false;
  startX = e.clientX;
  startY = e.clientY;
  lastX = e.clientX;
  startScrollY = window.scrollY;
  downAt = Date.now();
  // Avoid capturing touch pointer so native mobile vertical scrolling stays smooth
  if (e.pointerType !== 'touch') {
    stageRef.value?.setPointerCapture(e.pointerId);
  }
}

function onPointerMove(e: PointerEvent) {
  if (!isDragging) return;
  const totalDx = Math.abs(e.clientX - startX);
  const totalDy = Math.abs(e.clientY - startY);
  if (totalDx > 6 || totalDy > 6) {
    dragMoved = true;
  }
  // If user is scrolling vertically on touch, let the page scroll without spinning
  if (e.pointerType === 'touch' && totalDy > totalDx) {
    return;
  }
  const dx = e.clientX - lastX;
  lastX = e.clientX;
  rotation += dx * 0.008;
}

function onPointerCancel() {
  isDragging = false;
  dragMoved = true;
}

function onPointerUp(e: PointerEvent) {
  const wasDragging = isDragging;
  isDragging = false;
  const movedDist = Math.hypot(e.clientX - startX, e.clientY - startY);
  const scrolledDist = Math.abs(window.scrollY - startScrollY);
  const pressDuration = Date.now() - downAt;

  // Only treat as an intentional tap/click if finger/mouse barely moved and page did not scroll
  if (wasDragging && !dragMoved && movedDist < 8 && scrolledDist < 4 && pressDuration < 260) {
    const card = activeCard.value;
    if (card?.query) {
      router.push(`/products?q=${encodeURIComponent(card.query)}`);
    } else {
      router.push('/products');
    }
  }
}

function drawRoundedRect(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number
) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

function renderCardTextureCanvas(card: OrbitCard, img: HTMLImageElement | null): HTMLCanvasElement {
  const W = 360;
  const H = 440;
  const c = document.createElement('canvas');
  c.width = W;
  c.height = H;
  const ctx = c.getContext('2d')!;

  ctx.clearRect(0, 0, W, H);
  ctx.save();
  drawRoundedRect(ctx, 4, 4, W - 8, H - 8, 42);
  ctx.clip();

  // Base fallback fill
  ctx.fillStyle = '#0f172a';
  ctx.fillRect(0, 0, W, H);

  // Full-bleed HD product artwork (cover fit)
  if (img && img.naturalWidth > 0) {
    const scale = Math.max(W / img.naturalWidth, H / img.naturalHeight);
    const dw = img.naturalWidth * scale;
    const dh = img.naturalHeight * scale;
    ctx.drawImage(img, (W - dw) / 2, (H - dh) / 2, dw, dh);
  }

  // Sleek bottom dark gradient for crisp legibility
  const grad = ctx.createLinearGradient(0, H * 0.35, 0, H);
  grad.addColorStop(0, 'rgba(6, 10, 20, 0)');
  grad.addColorStop(0.55, 'rgba(6, 10, 20, 0.58)');
  grad.addColorStop(1, 'rgba(6, 10, 20, 0.94)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, W, H);

  // Glossy curved-glass sheen
  const sheen = ctx.createLinearGradient(0, 0, W, H * 0.7);
  sheen.addColorStop(0, 'rgba(255, 255, 255, 0.24)');
  sheen.addColorStop(0.35, 'rgba(255, 255, 255, 0.04)');
  sheen.addColorStop(0.6, 'rgba(255, 255, 255, 0)');
  ctx.fillStyle = sheen;
  ctx.fillRect(0, 0, W, H);

  // Crisp HiDPI typography
  ctx.font = '800 34px "Plus Jakarta Sans", system-ui, sans-serif';
  ctx.fillStyle = '#FFFFFF';
  ctx.shadowColor = 'rgba(0,0,0,0.65)';
  ctx.shadowBlur = 10;
  ctx.fillText(card.title, 26, H - 64, W - 52);

  ctx.shadowBlur = 0;
  ctx.font = '600 25px "Plus Jakarta Sans", system-ui, sans-serif';
  ctx.fillStyle = card.accent;
  ctx.fillText(card.sub, 26, H - 28, W - 52);

  ctx.restore();

  // Crisp glowing curved rim border
  drawRoundedRect(ctx, 5, 5, W - 10, H - 10, 41);
  ctx.lineWidth = 4;
  ctx.strokeStyle = 'rgba(255, 255, 255, 0.34)';
  ctx.stroke();

  return c;
}

onMounted(() => {
  const stage = stageRef.value;
  const backCanvas = backCanvasRef.value;
  const frontCanvas = frontCanvasRef.value;
  if (!stage || !backCanvas || !frontCanvas) return;

  const backCtx = backCanvas.getContext('2d');
  const frontCtx = frontCanvas.getContext('2d');
  if (!backCtx || !frontCtx) return;

  // Single offscreen WebGL canvas -> renders physically curved 3D cylinder meshes
  const glCanvas = document.createElement('canvas');
  const gl = glCanvas.getContext('webgl', {
    alpha: true,
    antialias: true,
    premultipliedAlpha: true,
  });
  if (!gl) return;

  const vsSource = `
    attribute vec3 aPos;
    attribute vec2 aUv;
    uniform mat4 uProj;
    uniform float uRotY;
    uniform float uCamZ;
    uniform float uCamY;
    varying vec2 vUv;
    varying float vWorldZ;
    void main() {
      float c = cos(uRotY);
      float s = sin(uRotY);
      vec3 p = vec3(
        aPos.x * c + aPos.z * s,
        aPos.y,
        -aPos.x * s + aPos.z * c
      );
      vWorldZ = p.z;
      vUv = aUv;
      vec3 camP = vec3(p.x, p.y - uCamY, p.z - uCamZ);
      gl_Position = uProj * vec4(camP, 1.0);
    }
  `;

  const fsSource = `
    precision mediump float;
    uniform sampler2D uTex;
    uniform float uPass;
    uniform float uRadius;
    varying vec2 vUv;
    varying float vWorldZ;
    void main() {
      if (uPass < 0.5 && vWorldZ >= 0.0) discard;
      if (uPass >= 0.5 && vWorldZ < 0.0) discard;
      vec4 tex = texture2D(uTex, vUv);
      if (tex.a < 0.02) discard;
      float depth = clamp((vWorldZ + uRadius) / (2.0 * uRadius), 0.0, 1.0);
      float alphaScale = mix(0.42, 1.0, depth);
      gl_FragColor = vec4(tex.rgb * alphaScale, tex.a * alphaScale);
    }
  `;

  function compile(type: number, src: string) {
    const sh = gl!.createShader(type)!;
    gl!.shaderSource(sh, src);
    gl!.compileShader(sh);
    return sh;
  }

  const prog = gl.createProgram()!;
  gl.attachShader(prog, compile(gl.VERTEX_SHADER, vsSource));
  gl.attachShader(prog, compile(gl.FRAGMENT_SHADER, fsSource));
  gl.linkProgram(prog);
  gl.useProgram(prog);

  const aPos = gl.getAttribLocation(prog, 'aPos');
  const aUv = gl.getAttribLocation(prog, 'aUv');
  const uProj = gl.getUniformLocation(prog, 'uProj');
  const uRotY = gl.getUniformLocation(prog, 'uRotY');
  const uCamZ = gl.getUniformLocation(prog, 'uCamZ');
  const uCamY = gl.getUniformLocation(prog, 'uCamY');
  const uPass = gl.getUniformLocation(prog, 'uPass');
  const uRadius = gl.getUniformLocation(prog, 'uRadius');
  const uTex = gl.getUniformLocation(prog, 'uTex');

  // Build physically BENT curved-cylinder mesh for each of the 10 cards (16 curved segments per card!)
  const R = 1.50;
  const CARD_H = 1.14;
  const Y_CENTER = 0.42;
  const ARC_SPAN = 0.50; // ~28.6 deg curved panel per card
  const SEG = 16;

  interface CardMesh {
    buf: WebGLBuffer;
    uvBuf: WebGLBuffer;
    count: number;
    tex: WebGLTexture;
    baseAngle: number;
  }

  const meshes: CardMesh[] = cards.map((card, i) => {
    const baseAngle = (i / cards.length) * Math.PI * 2;
    const verts: number[] = [];
    const uvs: number[] = [];

    for (let s = 0; s < SEG; s++) {
      const u0 = s / SEG;
      const u1 = (s + 1) / SEG;
      const th0 = baseAngle + (u0 - 0.5) * ARC_SPAN;
      const th1 = baseAngle + (u1 - 0.5) * ARC_SPAN;

      const x0 = R * Math.sin(th0);
      const z0 = R * Math.cos(th0);
      const x1 = R * Math.sin(th1);
      const z1 = R * Math.cos(th1);
      const yTop = Y_CENTER + CARD_H / 2;
      const yBot = Y_CENTER - CARD_H / 2;

      // Two triangles forming curved quad segment
      verts.push(
        x0, yTop, z0,
        x0, yBot, z0,
        x1, yTop, z1,
        x1, yTop, z1,
        x0, yBot, z0,
        x1, yBot, z1
      );
      uvs.push(
        u0, 0,
        u0, 1,
        u1, 0,
        u1, 0,
        u0, 1,
        u1, 1
      );
    }

    const buf = gl.createBuffer()!;
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(verts), gl.STATIC_DRAW);

    const uvBuf = gl.createBuffer()!;
    gl.bindBuffer(gl.ARRAY_BUFFER, uvBuf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(uvs), gl.STATIC_DRAW);

    const tex = gl.createTexture()!;
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, 1);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);

    // Initial fallback upload before image loads
    const initTex = renderCardTextureCanvas(card, null);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, initTex);

    // Load real 512x512 HD product image and re-upload crisp texture
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => {
      const texCanvas = renderCardTextureCanvas(card, img);
      gl.bindTexture(gl.TEXTURE_2D, tex);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, texCanvas);
    };
    img.src = card.image;

    return { buf, uvBuf, count: SEG * 6, tex, baseAngle };
  });

  function makePerspective(fovRad: number, aspect: number, near: number, far: number) {
    const f = 1.0 / Math.tan(fovRad / 2);
    const nf = 1 / (near - far);
    return new Float32Array([
      f / aspect, 0, 0, 0,
      0, f, 0, 0,
      0, 0, (far + near) * nf, -1,
      0, 0, 2 * far * near * nf, 0,
    ]);
  }

  let cw = 0;
  let ch = 0;
  function syncSize() {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const w = Math.max(frontCanvas!.clientWidth || stage!.clientWidth || 440, 200);
    const h = Math.max(frontCanvas!.clientHeight || stage!.clientHeight || 420, 200);
    const pw = Math.round(w * dpr);
    const ph = Math.round(h * dpr);
    if (pw !== cw || ph !== ch) {
      cw = pw;
      ch = ph;
      glCanvas.width = pw;
      glCanvas.height = ph;
      backCanvas!.width = pw;
      backCanvas!.height = ph;
      frontCanvas!.width = pw;
      frontCanvas!.height = ph;
      gl!.viewport(0, 0, pw, ph);
    }
  }

  gl.enable(gl.DEPTH_TEST);
  gl.enable(gl.BLEND);
  gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);

  function drawPass(passVal: number) {
    gl!.clearColor(0, 0, 0, 0);
    gl!.clear(gl!.COLOR_BUFFER_BIT | gl!.DEPTH_BUFFER_BIT);
    gl!.uniform1f(uPass, passVal);

    // Draw back-to-front per card for crisp alpha blending
    const ordered = meshes
      .map((m, idx) => ({ m, z: Math.cos(m.baseAngle + rotation), idx }))
      .sort((a, b) => a.z - b.z);

    for (const item of ordered) {
      const m = item.m;
      gl!.bindBuffer(gl!.ARRAY_BUFFER, m.buf);
      gl!.enableVertexAttribArray(aPos);
      gl!.vertexAttribPointer(aPos, 3, gl!.FLOAT, false, 0, 0);

      gl!.bindBuffer(gl!.ARRAY_BUFFER, m.uvBuf);
      gl!.enableVertexAttribArray(aUv);
      gl!.vertexAttribPointer(aUv, 2, gl!.FLOAT, false, 0, 0);

      gl!.activeTexture(gl!.TEXTURE0);
      gl!.bindTexture(gl!.TEXTURE_2D, m.tex);
      gl!.uniform1i(uTex, 0);

      gl!.drawArrays(gl!.TRIANGLES, 0, m.count);
    }
  }

  function animate() {
    syncSize();
    if (!isDragging) {
      rotation += 0.0052;
    }

    const aspect = cw / Math.max(ch, 1);
    const isMobile = (stage!.clientWidth || 400) < 500;
    const proj = makePerspective((isMobile ? 44 : 41) * (Math.PI / 180), aspect, 0.1, 40);

    gl!.uniformMatrix4fv(uProj, false, proj);
    gl!.uniform1f(uRotY, rotation);
    gl!.uniform1f(uCamZ, isMobile ? 4.65 : 3.92);
    gl!.uniform1f(uCamY, isMobile ? 0.04 : 0.08);
    gl!.uniform1f(uRadius, R);

    // Pass 0: Back half of curved cylinder (behind VR character)
    drawPass(0.0);
    backCtx!.clearRect(0, 0, cw, ch);
    backCtx!.drawImage(glCanvas, 0, 0);

    // Pass 1: Front half of curved cylinder (in front of VR character)
    drawPass(1.0);
    frontCtx!.clearRect(0, 0, cw, ch);
    frontCtx!.drawImage(glCanvas, 0, 0);

    // Track front-most card for visor reflection & subtle head follow
    let bestCos = -2;
    let frontIdx = 0;
    let frontSin = 0;
    for (let i = 0; i < cards.length; i++) {
      const a = (i / cards.length) * Math.PI * 2 + rotation;
      const c = Math.cos(a);
      if (c > bestCos) {
        bestCos = c;
        frontIdx = i;
        frontSin = Math.sin(a);
      }
    }

    const lookAngle = frontSin * 9;
    const lookShiftX = frontSin * 4;
    headTransform.value = `translateX(${lookShiftX.toFixed(1)}px) rotate(${lookAngle.toFixed(1)}deg)`;
    if (frontIdx !== activeIndex.value) {
      activeIndex.value = frontIdx;
    }

    rafId = window.requestAnimationFrame(animate);
  }

  rafId = window.requestAnimationFrame(animate);
});

onBeforeUnmount(() => {
  if (rafId) window.cancelAnimationFrame(rafId);
});
</script>

<template>
  <div
    ref="stageRef"
    class="hero-orbit-stage relative w-full h-[300px] sm:h-[365px] overflow-visible select-none"
    @pointerdown="onPointerDown"
    @pointermove="onPointerMove"
    @pointerup="onPointerUp"
    @pointercancel="onPointerCancel"
  >
    <!-- Soft Ambient Glow synced with active product -->
    <div
      class="pointer-events-none absolute left-1/2 top-[30%] -translate-x-1/2 -translate-y-1/2 w-72 sm:w-80 h-40 rounded-full opacity-25 blur-3xl transition-all duration-500"
      :style="{
        background: `radial-gradient(circle, ${activeCard.glow} 0%, transparent 70%)`,
        zIndex: 1,
      }"
    />

    <!-- Back Half of Physically Curved 3D Cylinder (behind character) -->
    <canvas
      ref="backCanvasRef"
      class="orbit-canvas pointer-events-none"
      style="z-index: 20;"
    />

    <!-- Central Larger Stylized Mendangak VR Character -->
    <div class="center-character">
      <svg class="vr-svg-char" viewBox="0 0 210 215" fill="none" xmlns="http://www.w3.org/2000/svg">
        <defs>
          <linearGradient id="ksSuitGrad" x1="105" y1="158" x2="105" y2="215" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stop-color="#1E293B" />
            <stop offset="100%" stop-color="#0B1120" />
          </linearGradient>
          <linearGradient id="ksNeckGrad" x1="105" y1="115" x2="105" y2="165" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stop-color="#1E293B" />
            <stop offset="55%" stop-color="#334155" />
            <stop offset="100%" stop-color="#1E293B" />
          </linearGradient>
          <linearGradient id="ksFaceUpGrad" x1="105" y1="54" x2="105" y2="132" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stop-color="#64748B" />
            <stop offset="45%" stop-color="#475569" />
            <stop offset="100%" stop-color="#1E293B" />
          </linearGradient>
          <linearGradient id="ksVisorUpGrad" x1="60" y1="56" x2="150" y2="90" gradientUnits="userSpaceOnUse">
            <stop offset="0%" stop-color="#0F172A" />
            <stop offset="50%" :stop-color="activeCard.glow" />
            <stop offset="100%" stop-color="#0F172A" />
          </linearGradient>
          <linearGradient id="ksSkyBeamGrad" x1="105" y1="78" x2="105" y2="0" gradientUnits="userSpaceOnUse">
            <stop offset="0%" :stop-color="activeCard.glow" stop-opacity="0.4" />
            <stop offset="100%" :stop-color="activeCard.glow" stop-opacity="0" />
          </linearGradient>
          <clipPath id="ksVisorUpClip">
            <path d="M62 72 C75 56, 135 56, 148 72 C148 86, 138 92, 105 90 C72 92, 62 86, 62 72 Z" />
          </clipPath>
        </defs>

        <!-- Upward Holographic Sightline Cone -->
        <path d="M66 76 L6 0 L204 0 L144 76 Z" fill="url(#ksSkyBeamGrad)" opacity="0.72" />

        <!-- Shoulders / Jacket -->
        <path d="M24 215 C32 174 60 158 105 158 C150 158 178 174 186 215 Z" fill="url(#ksSuitGrad)" stroke="#334155" stroke-width="1.6" />
        <path d="M78 160 L105 182 L132 160" stroke="#3B82F6" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
        <text x="105" y="201" text-anchor="middle" fill="#93C5FD" font-size="13" font-weight="800" font-family="Plus Jakarta Sans, system-ui, sans-serif">ks.</text>

        <!-- Exposed Elongated Neck (Mendangak Pose) -->
        <path d="M87 124 L84 164 C92 171 118 171 126 164 L123 124 Z" fill="url(#ksNeckGrad)" />
        <path d="M96 138 C101 142 109 142 114 138" stroke="#64748B" stroke-width="1.3" stroke-linecap="round" opacity="0.55" />

        <!-- Animated Head Group (Mendangak + Tracking) -->
        <g class="head-group" :style="{ transform: headTransform }">
          <path d="M62 84 C56 62 74 44 105 44 C136 44 154 62 148 84 L144 104 C132 94 78 94 66 104 Z" fill="#0F172A" />

          <rect x="52" y="80" width="10" height="22" rx="5" fill="#1E293B" stroke="#60A5FA" stroke-width="1.5" transform="rotate(-12 57 91)" />
          <rect x="148" y="80" width="10" height="22" rx="5" fill="#1E293B" stroke="#60A5FA" stroke-width="1.5" transform="rotate(12 153 91)" />

          <!-- Raised Chin & Underside Jaw -->
          <path d="M65 86 C65 62 80 50 105 50 C130 50 145 62 145 86 C145 108 128 134 105 136 C82 134 65 108 65 86 Z" fill="url(#ksFaceUpGrad)" stroke="#64748B" stroke-width="1.4" />
          <path d="M74 114 C86 126 124 126 136 114 C128 130 117 136 105 136 C93 136 82 130 74 114 Z" fill="#0F172A" opacity="0.48" />

          <!-- Upward Nose Tip & Smile -->
          <path d="M100 97 Q105 92 110 97" stroke="#CBD5E1" stroke-width="1.8" stroke-linecap="round" opacity="0.75" />
          <path d="M93 108 C98 113 112 113 117 108" stroke="#E2E8F0" stroke-width="2.2" stroke-linecap="round" />

          <!-- VR Visor Underside Rim -->
          <path d="M58 76 C72 60, 138 60, 152 76 C152 92, 139 98, 105 96 C71 98, 58 92, 58 76 Z" fill="#0B1120" stroke="#93C5FD" stroke-width="2" />
          <path d="M66 91 C82 95, 128 95, 144 91" stroke="#38BDF8" stroke-width="1.4" stroke-linecap="round" opacity="0.7" />

          <!-- Upward-Facing VR Visor Glass -->
          <path d="M62 72 C75 56, 135 56, 148 72 C148 86, 138 92, 105 90 C72 92, 62 86, 62 72 Z" fill="url(#ksVisorUpGrad)" />

          <!-- Live Reflection inside Visor -->
          <g clip-path="url(#ksVisorUpClip)">
            <rect x="70" y="65" width="14" height="19" rx="3" fill="#FFFFFF" opacity="0.22" transform="rotate(-12 77 74)" />
            <rect x="96" y="61" width="18" height="23" rx="4" fill="#FFFFFF" opacity="0.34" />
            <rect x="126" y="65" width="14" height="19" rx="3" fill="#FFFFFF" opacity="0.22" transform="rotate(12 133 74)" />
            <text x="105" y="79" text-anchor="middle" fill="#FFFFFF" font-size="11.5" font-weight="800" font-family="Plus Jakarta Sans, system-ui, sans-serif" opacity="0.95">
              {{ activeCard.short }}
            </text>
            <path d="M68 65 C86 57, 124 57, 142 65" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" opacity="0.45" />
          </g>
        </g>
      </svg>
    </div>

    <!-- Front Half of Physically Curved 3D Cylinder (in front of character) -->
    <canvas
      ref="frontCanvasRef"
      class="orbit-canvas pointer-events-none"
      style="z-index: 60;"
    />
  </div>
</template>

<style scoped>
.hero-orbit-stage {
  cursor: grab;
  touch-action: pan-y;
  isolation: isolate;
  z-index: 0;
}
.hero-orbit-stage:active {
  cursor: grabbing;
}
.orbit-canvas {
  position: absolute;
  top: -28px;
  left: -12px;
  width: calc(100% + 24px);
  height: calc(100% + 40px);
  display: block;
}
@media (min-width: 640px) {
  .orbit-canvas {
    top: -48px;
    left: -40px;
    width: calc(100% + 80px);
    height: calc(100% + 64px);
  }
}
.center-character {
  position: absolute;
  left: 50%;
  bottom: -6px;
  transform: translateX(-50%);
  z-index: 45;
  pointer-events: none;
  filter: drop-shadow(0 16px 24px rgba(0, 0, 0, 0.3));
}
.vr-svg-char {
  width: 204px;
  height: auto;
  display: block;
}
@media (min-width: 640px) {
  .vr-svg-char {
    width: 266px;
  }
}
.head-group {
  transform-origin: 105px 150px;
  transition: transform 0.2s ease-out;
}
</style>
