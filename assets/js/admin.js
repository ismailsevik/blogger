/* ============================================================
   Self-Hosted Blogger PHP — Full Admin Dashboard SPA (1-to-1)
   ============================================================ */
(function () {
  'use strict';

  const body = document.body;
  let state = {
    blogId: parseInt(body.dataset.blogId || '1', 10),
    csrf: body.dataset.csrf || '',
    basePath: body.dataset.basePath || '',
    adminBase: body.dataset.adminBase || ((body.dataset.basePath || '') + '/admin'),
    baseUrl: body.dataset.baseUrl || location.origin,
    section: body.dataset.initialSection || 'posts',
    blog: null,
    blogUrl: '/',
    blogs: [],
    themes: [],
    user: null,
    isAdmin: false,
    authorPermissions: {},
    searchQuery: '',
    postStatusFilter: 'all',
    postCategoryFilter: '',
    activityFilter: 'all',
    commentFilter: 'published',
    statsRange: '7d',
    selectedPosts: new Set(),
    trashTab: 'all',
    trashSearch: '',
    selectedTrash: new Set(),
    trashCount: 0,
    updateStatus: null,
    updateAutoChecked: false
  };

  const isAdminUser = () => !!(state.isAdmin || (state.user && state.user.role === 'admin'));
  const canDo = (perm) => {
    if (isAdminUser()) return true;
    const p = state.authorPermissions || {};
    return !!parseInt(p[perm] || 0, 10);
  };
  const SECTION_PERM_MAP = {
    posts: 'section_posts',
    stats: 'section_stats',
    activity: 'section_activity',
    comments: 'section_comments',
    earnings: 'section_earnings',
    pages: 'section_pages',
    layout: 'section_layout',
    theme: 'section_theme',
    settings: 'section_settings',
    reading: 'section_reading',
    trash: 'section_trash'
  };
  const canAccessSection = (sec) => {
    const req = SECTION_PERM_MAP[sec];
    return req ? canDo(req) : true;
  };
  const firstAllowedSection = () => {
    const order = ['posts', 'pages', 'comments', 'stats', 'activity', 'reading', 'trash', 'layout', 'theme', 'earnings', 'settings'];
    for (const s of order) {
      if (canAccessSection(s)) return s;
    }
    return '';
  };
  function applyRoleVisibility() {
    const newBlogBtn = document.getElementById('openNewBlogBtn');
    if (newBlogBtn) newBlogBtn.style.display = isAdminUser() ? '' : 'none';
    const newPostFab = document.getElementById('newPostFab');
    if (newPostFab) {
      const canPosts = canDo('section_posts');
      const canPages = canDo('section_pages');
      if (!canPosts && !canPages) {
        newPostFab.style.display = 'none';
      } else {
        newPostFab.style.display = '';
        newPostFab.href = adminBase() + (canPosts ? '/editor/yeni' : '/editor/yeni-sayfa');
      }
    }
    document.querySelectorAll('#drawerNav .nav-item[data-section]').forEach((el) => {
      el.style.display = canAccessSection(el.dataset.section) ? '' : 'none';
    });
  }

  const ws = document.getElementById('workspace');
  const modalOverlay = document.getElementById('modalOverlay');
  const modalDialog = document.getElementById('modalDialog');
  const modalTitle = document.getElementById('modalTitle');
  const modalBody = document.getElementById('modalBody');
  const modalFooter = document.getElementById('modalFooter');
  const snackbar = document.getElementById('snackbar');

  const esc = (s) => String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;');

  const splitFileName = (name) => {
    const raw = String(name || '').trim();
    const dot = raw.lastIndexOf('.');
    if (dot > 0 && dot < raw.length - 1) {
      return { base: raw.slice(0, dot), ext: raw.slice(dot).toLowerCase() };
    }
    return { base: raw || 'dosya', ext: '' };
  };

  async function uploadMediaWithName(file, customName) {
    const fd = new FormData();
    fd.append('file', file);
    const cleaned = String(customName || '').trim();
    if (cleaned) fd.append('custom_name', cleaned);
    return apiPost('upload_media', fd, true);
  }

  // Official Google Material Symbols Outlined SVG paths (fonts.google.com/icons)
  const MS_PATHS = {
    comment: 'M240-400h480v-80H240v80Zm0-120h480v-80H240v80Zm0-120h480v-80H240v80ZM880-80 720-240H160q-33 0-56.5-23.5T80-320v-480q0-33 23.5-56.5T160-880h640q33 0 56.5 23.5T880-800v720ZM160-320h594l46 45v-525H160v480Z',
    bar_chart: 'M160-160v-440h160v440H160Zm240 0v-640h160v640H400Zm240 0v-280h160v280H640Z',
    draft: 'M280-200v-80h284q63 0 109.5-40T720-420q0-60-46.5-100T564-560H312l104 104-56 56-200-200 200-200 56 56-104 104h252q97 0 166.5 63T800-420q0 94-69.5 157T564-200H280Z',
    publish: 'M120-160v-640l760 320-760 320Zm80-120 474-200-474-200v140l240 60-240 60v140Z',
    visibility: 'M480-320q75 0 127.5-52.5T660-500q0-75-52.5-127.5T480-680q-75 0-127.5 52.5T300-500q0 75 52.5 127.5T480-320Zm0-72q-45 0-76.5-31.5T372-500q0-45 31.5-76.5T480-608q45 0 76.5 31.5T588-500q0 45-31.5 76.5T480-392Zm0 192q-146 0-266-81.5T40-500q54-137 174-218.5T480-800q146 0 266 81.5T920-500q-54 137-174 218.5T480-200Z',
    delete: 'M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360Z',
    check: 'M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z',
    reply: 'M760-200v-160q0-50-35-85t-85-35H273l144 144-57 56-240-240 240-240 57 56-144 144h367q83 0 141.5 58.5T840-360v160h-80Z',
    report: 'M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240ZM330-120 120-330v-300l210-210h300l210 210v300L630-120H330Zm34-80h232l164-164v-232L596-760H364L200-596v232l164 164Z',
    arrow_up: 'M440-160v-487L216-423l-56-57 320-320 320 320-56 57-224-224v487h-80Z',
    arrow_down: 'M440-800v487L216-537l-56 57 320 320 320-320-56-57-224 224v-487h-80Z',
    add: 'M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z',
    open_in_new: 'M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h280v80H200v560h560v-280h80v280q0 33-23.5 56.5T760-120H200Zm188-212-56-56 372-372H560v-80h280v280h-80v-144L388-332Z',
    close: 'm256-200-56-56 224-224-224-224 56-56 224 224 224-224 56 56-224 224 224 224-56 56-224-224-224 224Z',
    chevron_right: 'M504-480 320-664l56-56 240 240-240 240-56-56 184-184Z',
    palette: 'M480-80q-82 0-155-31.5t-127.5-86Q143-252 111.5-325T80-480q0-83 32.5-156t88-127Q256-817 330-848.5T488-880q80 0 151 27.5t124.5 76q53.5 48.5 85 115T880-518q0 115-70 176.5T640-280h-74q-9 0-12.5 5t-3.5 11q0 12 15 34.5t15 51.5q0 50-27.5 74T480-80Zm0-400Zm-220 40q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm120-160q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm200 0q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm120 160q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Z',
    mail: 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm320-280L160-640v400h640v-400L480-440Zm0-80 320-200H160l320 200ZM160-640v-80 480-400Z',
    edit: 'M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z',
    label: 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h440q19 0 36 8.5t28 23.5l216 288-216 288q-11 15-28 23.5t-36 8.5H160Zm0-80h440l180-240-180-240H160v480Z',
    visibility_off: 'm644-428-58-58q9-47-27-88t-93-32l-58-58q17-8 34.5-12t37.5-4q75 0 127.5 52.5T660-500q0 20-4 37.5T644-428Zm128 126-58-56q38-29 67.5-63.5T832-500q-50-101-143.5-160.5T480-720q-29 0-57 4t-55 12l-62-62q41-17 84-25.5t90-8.5q151 0 269 83.5T920-500q-23 59-60.5 109.5T772-302Zm20 246L624-222q-35 11-70.5 16.5T480-200q-151 0-269-83.5T40-500q21-53 53-98.5t73-81.5L56-792l56-56 736 736-56 56ZM222-624q-29 26-53 57t-41 67q50 101 143.5 160.5T480-280q20 0 39-2.5t39-5.5l-36-38q-11 3-21 4.5t-21 1.5q-75 0-127.5-52.5T300-500q0-11 1.5-21t4.5-21l-84-82Z',
    upload: 'M440-320v-326L336-542l-56-58 200-200 200 200-56 58-104-104v326h-80ZM240-160q-33 0-56.5-23.5T160-240v-120h80v120h480v-120h80v120q0 33-23.5 56.5T720-160H240Z',
    download: 'M480-320 280-520l56-58 104 104v-326h80v326l104-104 56 58-200 200ZM240-160q-33 0-56.5-23.5T160-240v-120h80v120h480v-120h80v120q0 33-23.5 56.5T720-160H240Z',
    code: 'M320-240 80-480l240-240 57 57-184 184 183 183-56 56Zm320 0-57-57 184-184-183-183 56-56 240 240-240 240Z',
    menu_book: 'M560-564v-68q33-14 67.5-21t72.5-7q26 0 51 4t49 10v64q-24-9-48.5-13.5T700-600q-38 0-73 9.5T560-564Zm0 220v-68q33-14 67.5-21t72.5-7q26 0 51 4t49 10v64q-24-9-48.5-13.5T700-380q-38 0-73 9t-67 27Zm0-110v-68q33-14 67.5-21t72.5-7q26 0 51 4t49 10v64q-24-9-48.5-13.5T700-490q-38 0-73 9.5T560-454ZM260-320q47 0 91.5 10.5T440-278v-394q-41-24-87-36t-93-12q-36 0-71.5 7T120-692v396q35-12 69.5-18t70.5-6Zm260 42q44-21 88.5-31.5T700-320q36 0 70.5 6t69.5 18v-396q-33-14-68.5-21t-71.5-7q-47 0-93 12t-87 36v394Zm-40 118q-48-38-104-59t-116-21q-42 0-82.5 11T100-198q-21 11-40.5-1T40-234v-482q0-11 5.5-21T62-752q46-24 96-36t102-12q58 0 113.5 15T480-740q51-30 106.5-45T700-800q52 0 102 12t96 36q11 5 16.5 15t5.5 21v482q0 23-19.5 35t-40.5 1q-37-20-77.5-31T700-240q-60 0-116 21t-104 59Z',
    sync: 'M160-160v-80h110l-16-14q-52-46-73-105t-21-119q0-111 66.5-197.5T400-790v84q-72 26-116 88.5T240-478q0 45 17 87.5t53 78.5l10 10v-98h80v240H160Zm400-10v-84q72-26 116-88.5T720-482q0-45-17-87.5T650-648l-10-10v98h-80v-240h240v80H690l16 14q49 49 71.5 106.5T800-482q0 111-66.5 197.5T560-170Z',
    settings: 'm370-80-16-128q-13-5-24.5-12T307-235l-119 50L78-375l103-78q-1-7-1-13.5v-27q0-6.5 1-13.5L78-585l110-190 119 50q11-8 23-15t24-12l16-128h220l16 128q13 5 24.5 12t22.5 15l119-50 110 190-103 78q1 7 1 13.5v27q0 6.5-2 13.5l103 78-110 190-118-50q-11 8-23 15t-24 12L590-80H370Zm112-260q58 0 99-41t41-99q0-58-41-99t-99-41q-59 0-99.5 41T342-480q0 58 40.5 99t99.5 41Z',
    group: 'M40-160v-112q0-34 17.5-62.5T104-378q62-31 126-46.5T360-440q66 0 130 15.5T616-378q29 15 46.5 43.5T680-272v112H40Zm720 0v-120q0-44-24.5-84.5T666-434q51 6 96 20.5t84 35.5q36 20 55 44.5t19 53.5v120H760ZM360-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47Zm400-160q0 66-47 113t-113 47q-11 0-28-2.5t-28-5.5q27-32 41.5-71t14.5-81q0-42-14.5-81T544-792q14-5 28-6.5t28-1.5q66 0 113 47t47 113Z',
    shield: 'M480-80q-139-35-229.5-159.5T160-516v-244l320-120 320 120v244q0 152-90.5 276.5T480-80Zm0-84q104-33 172-132t68-220v-189l-240-90-240 90v189q0 121 68 220t172 132Z',
    rss_feed: 'M200-120q-33 0-56.5-23.5T120-200q0-33 23.5-56.5T200-280q33 0 56.5 23.5T280-200q0 33-23.5 56.5T200-120Zm480 0q0-117-44-218.5T516-516q-76-76-177.5-120T120-680v-120q142 0 265 53t216 146q93 93 146 216t53 265H680Zm-240 0q0-67-25-124.5T346-346q-44-44-101.5-69T120-440v-120q92 0 171.5 34.5T431-431q60 60 94.5 139.5T560-120H440Z',
    link: 'M440-280H280q-83 0-141.5-58.5T80-480q0-83 58.5-141.5T280-680h160v80H280q-50 0-85 35t-35 85q0 50 35 85t85 35h160v80ZM320-440v-80h320v80H320Zm200 160v-80h160q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280H520Z',
    inbox: 'M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-120H640q-30 38-71.5 59T480-240q-47 0-88.5-21T320-320H200v120Zm280-120q38 0 69-22t43-58h168v-360H200v360h168q12 36 43 58t69 22Z',
    history: 'M480-120q-138 0-240.5-91.5T122-440h82q14 104 92.5 172T480-200q117 0 198.5-81.5T760-480q0-117-81.5-198.5T480-760q-69 0-129 32t-101 88h110v80H120v-240h80v94q51-64 124.5-99T480-840q75 0 140.5 28.5t114 77q48.5 48.5 77 114T840-480q0 75-28.5 140.5t-77 114q-48.5 48.5-114 77T480-120Zm112-192L440-464v-216h80v184l128 128-56 56Z',
    brush: 'M240-120q-45 0-89-22t-71-58q26 0 53-20.5t27-59.5q0-50 35-85t85-35q50 0 85 35t35 85q0 66-47 113t-113 47Zm0-80q33 0 56.5-23.5T320-280q0-17-11.5-28.5T280-320q-17 0-28.5 11.5T240-280q0 23-5.5 42T220-202q5 2 10 2h10Zm230-160L360-470l358-358q11-11 27.5-11.5T774-828l54 54q12 12 12 28t-12 28L470-360Z',
    send: 'M120-160v-640l760 320-760 320Zm80-120 474-200-474-200v140l240 60-240 60v140Z',
    widgets: 'M520-600v-240h320v240H520ZM120-440v-400h320v400H120Zm400 320v-400h320v400H520Zm-400 0v-240h320v240H120Zm80-400h160v-240H200v240Zm400 320h160v-240H600v240Zm0-480h160v-80H600v80ZM200-200h160v-80H200v80Z',
    article: 'M280-280h280v-80H280v80Zm0-160h400v-80H280v80Zm0-160h400v-80H280v80Zm-80 480q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Z',
    image: 'M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm0-80h560v-560H200v560Zm40-80h480L570-480 450-320l-90-120-120 160Z',
    search: 'M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z',
    star: 'm354-287 126-76 126 77-33-144 111-96-146-13-58-136-58 135-146 13 111 97-33 143ZM233-120l65-281L80-590l288-25 112-265 112 265 288 25-218 189 65 281-247-149-247 149Z',
    schedule: 'm612-292 56-56-148-148v-184h-80v216l172 172ZM480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q133 0 226.5-93.5T800-480q0-133-93.5-226.5T480-800q-133 0-226.5 93.5T160-480q0 133 93.5 226.5T480-160Z',
    tune: 'M440-120v-240h80v80h320v80H520v80h-80Zm-320-80v-80h240v80H120Zm160-160v-80H120v-80h160v-80h80v240h-80Zm160-80v-80h400v80H440Zm160-160v-240h80v80h160v80H680v80h-80Zm-480-80v-80h400v80H120Z',
    checklist: 'M222-200 80-342l56-56 85 85 170-170 56 57-225 226Zm0-320L80-662l56-56 85 85 170-170 56 57-225 226Zm298 240v-80h360v80H520Zm0-320v-80h360v80H520Z',
    filter_list: 'M400-240v-80h160v80H400ZM240-440v-80h480v80H240ZM120-640v-80h720v80H120Z',
    arrow_drop_down: 'M480-360 280-560h400L480-360Z',
    desktop: 'M80-120v-80h800v80H80Zm80-120q-33 0-56.5-23.5T80-320v-440q0-33 23.5-56.5T160-840h640q33 0 56.5 23.5T880-760v440q0 33-23.5 56.5T800-240H160Zm0-80h640v-440H160v440Z',
    tablet: 'M120-160q-33 0-56.5-23.5T40-240v-480q0-33 23.5-56.5T120-800h720q33 0 56.5 23.5T920-720v480q0 33-23.5 56.5T840-160H120Zm80-80h560v-480H200v480Z',
    mobile: 'M280-40q-33 0-56.5-23.5T200-120v-720q0-33 23.5-56.5T280-920h400q33 0 56.5 23.5T760-840v720q0 33-23.5 56.5T680-40H280Zm0-120v40h400v-40H280Zm0-80h400v-480H280v480Zm0-560h400v-40H280v40Z',
    undo: 'M280-200v-80h284q63 0 109.5-40T720-420q0-60-46.5-100T564-560H312l104 104-56 56-200-200 200-200 56 56-104 104h252q97 0 166.5 63T800-420q0 94-69.5 157T564-200H280Z',
    person: 'M480-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Z',
    camera: 'M480-260q75 0 127.5-52.5T660-440q0-75-52.5-127.5T480-620q-75 0-127.5 52.5T300-440q0 75 52.5 127.5T480-260Zm0-80q-42 0-71-29t-29-71q0-42 29-71t71-29q42 0 71 29t29 71q0 42-29 71t-71 29ZM160-120q-33 0-56.5-23.5T80-200v-480q0-33 23.5-56.5T160-760h126l74-80h240l74 80h126q33 0 56.5 23.5T880-680v480q0 33-23.5 56.5T800-120H160Z',
    lock: 'M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm0-80h480v-400H240v400Zm240-120q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z',
    public: 'M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm-40-82v-78q-33 0-56.5-23.5T360-320v-40L168-552q-3 18-5.5 36t-2.5 36q0 121 79.5 212T440-162Zm276-102q20-22 36-47.5t26.5-53q10.5-27.5 16-56.5t5.5-59q0-98-54.5-179T600-776v16q0 33-23.5 56.5T520-680h-80v80q0 17-11.5 28.5T400-560h-80v80h240q17 0 28.5 11.5T600-440v120h40q26 0 47 15.5t29 40.5Z',
    badge: 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720v480q0 33-23.5 56.5T800-160H160Zm0-80h640v-480H160v480Zm80-80h240v-80H240v80Zm320-160h160v-80H560v80Zm-320 0h240v-80H240v80Zm0-160h480v-80H240v80Z',
    smart_toy: 'M160-360q-50 0-85-35t-35-85q0-50 35-85t85-35v-80q0-33 23.5-56.5T240-760h120q0-50 35-85t85-35q50 0 85 35t35 85h120q33 0 56.5 23.5T800-680v80q50 0 85 35t35 85q0 50-35 85t-85 35v160q0 33-23.5 56.5T720-120H240q-33 0-56.5-23.5T160-200v-160Zm200-80q25 0 42.5-17.5T420-500q0-25-17.5-42.5T360-560q-25 0-42.5 17.5T300-500q0 25 17.5 42.5T360-440Zm240 0q25 0 42.5-17.5T660-500q0-25-17.5-42.5T600-560q-25 0-42.5 17.5T540-500q0 25 17.5 42.5T600-440ZM320-280h320v-80H320v80Zm-80 80h480v-480H240v480Z',
    block: 'M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q54 0 104-17.5t92-50.5L228-676q-33 42-50.5 92T160-480q0 134 93 227t227 93Zm252-124q33-42 50.5-92T800-480q0-134-93-227t-227-93q-54 0-104 17.5T284-732l448 448Z',
    person_add: 'M720-400v-120H600v-80h120v-120h80v120h120v80H800v120h-80Zm-360-80q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM40-160v-112q0-34 17.5-62.5T104-378q62-31 126-46.5T360-440q66 0 130 15.5T616-378q29 15 46.5 43.5T680-272v112H40Zm80-80h480v-32q0-11-5.5-20T580-306q-54-27-109-40.5T360-360q-56 0-111 13.5T140-306q-9 5-14.5 14t-5.5 20v32Zm240-320q33 0 56.5-23.5T440-640q0-33-23.5-56.5T360-720q-33 0-56.5 23.5T280-640q0 33 23.5 56.5T360-560Z',
    content_copy: 'M360-240q-33 0-56.5-23.5T280-320v-480q0-33 23.5-56.5T360-880h360q33 0 56.5 23.5T800-800v480q0 33-23.5 56.5T720-240H360Zm0-80h360v-480H360v480ZM200-80q-33 0-56.5-23.5T120-160v-560h80v560h440v80H200Zm160-240v-480 480Z',
    link_off: 'M770-302 652-420q-10 25-26 47.5T588-334l57 57q42-22 76.5-56.5T770-302ZM320-440v-80h128l80 80H320Zm472 384L620-228q-23 11-48.5 19.5T520-200v-80q17 0 33.5-3t31.5-9L440-437v157H280q-83 0-141.5-58.5T80-480q0-78 52-135.5T263-679L56-886l56-56 736 736-56 56ZM280-360h80v-157L222-655q-30 22-46 53.5T160-532v52q0 50 35 85t85 35Zm400 80q-21 0-40.5-3.5T602-294l-61-61q18 8 38.5 11.5T620-340h60q50 0 85-35t35-85q0-50-35-85t-85-35H520v-80h160q83 0 141.5 58.5T880-480q0 83-58.5 141.5T680-280Z',
    key: 'M280-400q-33 0-56.5-23.5T200-480q0-33 23.5-56.5T280-560q33 0 56.5 23.5T360-480q0 33-23.5 56.5T280-400Zm0 160q-100 0-170-70T40-480q0-100 70-170t170-70q67 0 121.5 33t86.5 87h352l120 120-180 180-80-60-80 60-85-60h-47q-32 54-86.5 87T280-240Zm0-80q56 0 98.5-34t56.5-86h125l58 41 82-61 71 55 75-75-40-40H435q-14-52-56.5-86T280-640q-66 0-113 47t-47 113q0 66 47 113t113 47Z',
    playlist_play: 'M120-320v-80h320v80H120Zm0-160v-80h480v80H120Zm0-160v-80h480v80H120Zm520 520v-320l240 160-240 160Z',
    payments: 'M560-440q-50 0-85-35t-35-85q0-50 35-85t85-35q50 0 85 35t35 85q0 50-35 85t-85 35ZM280-320q-33 0-56.5-23.5T200-400v-320q0-33 23.5-56.5T280-800h560q33 0 56.5 23.5T920-720v320q0 33-23.5 56.5T840-320H280Zm80-80h400q0-33 23.5-56.5T840-480v-160q-33 0-56.5-23.5T760-720H360q0 33-23.5 56.5T280-640v160q33 0 56.5 23.5T360-400Zm440 240H120q-33 0-56.5-23.5T40-240v-440h80v440h680v80ZM280-400v-320 320Z',
    credit_card: 'M880-720v480q0 33-23.5 56.5T800-160H160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h640q33 0 56.5 23.5T880-720Zm-720 80h640v-80H160v80Zm0 160v240h640v-240H160Z',
    account_balance: 'M200-280v-280h80v280h-80Zm240 0v-280h80v280h-80ZM80-120v-80h800v80H80Zm600-160v-280h80v280h-80ZM80-640v-80l400-200 400 200v80H80Z',
    wallet: 'M200-200v-560 560Zm0 80q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v100h-80v-100H200v560h560v-100h80v100q0 33-23.5 56.5T760-120H200Zm320-160q-33 0-56.5-23.5T440-360v-240q0-33 23.5-56.5T520-680h280q33 0 56.5 23.5T880-600v240q0 33-23.5 56.5T800-280H520Zm280-80v-240H520v240h280Zm-160-60q25 0 42.5-17.5T700-480q0-25-17.5-42.5T640-540q-25 0-42.5 17.5T580-480q0 25 17.5 42.5T640-420Z',
    shopping_bag: 'M240-80q-33 0-56.5-23.5T160-160v-480q0-33 23.5-56.5T240-720h80q0-66 47-113t113-47q66 0 113 47t47 113h80q33 0 56.5 23.5T800-640v480q0 33-23.5 56.5T720-80H240Zm160-640h160q0-33-23.5-56.5T480-800q-33 0-56.5 23.5T400-720Z',
    crypto: 'M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm-40-160h80v-40h40q33 0 56.5-23.5T640-360v-40q0-24-13-43t-35-29q22-10 35-29t13-43v-40q0-33-23.5-56.5T560-640h-40v-40h-80v40H360v80h200v40H360v80h200v40H360v80h80v40Z',
    system_update: 'M480-320 280-520l56-58 104 104v-326h80v326l104-104 56 58-200 200ZM240-160q-33 0-56.5-23.5T160-240v-120h80v120h480v-120h80v120q0 33-23.5 56.5T720-160H240Z',
    restore_from_trash: 'M440-320h80v-166l64 62 56-56-160-160-160 160 56 56 64-62v166ZM280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520Z',
    description: 'M320-240h320v-80H320v80Zm0-160h320v-80H320v80ZM240-80q-33 0-56.5-23.5T160-160v-640q0-33 23.5-56.5T240-880h320l240 240v480q0 33-23.5 56.5T720-80H240Zm280-520v-200H240v640h480v-440H520Z',
    folder_file: 'M160-160q-33 0-56.5-23.5T80-240v-480q0-33 23.5-56.5T160-800h240l80 80h320q33 0 56.5 23.5T880-640v400q0 33-23.5 56.5T800-160H160Zm0-80h640v-400H447l-80-80H160v480Z'
  };
  const msIcon = (name, size = 18) =>
    `<span class="ms-ico"><svg viewBox="0 -960 960 960" width="${size}" height="${size}"><path fill="currentColor" d="${MS_PATHS[name] || ''}"/></svg></span>`;

  let toastTimer = null;
  function toast(msg) {
    snackbar.textContent = msg;
    snackbar.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => snackbar.classList.remove('show'), 3200);
  }

  // Interactive Icon Tooltip (shows action name on hover, focus, tap & click — works on Android & Desktop)
  const iconTipEl = document.createElement('div');
  iconTipEl.className = 'icon-tip-pop';
  document.body.appendChild(iconTipEl);
  let iconTipTimer = null;
  function showIconTip(target, autoHideMs = 0) {
    if (!target) return;
    const text = target.getAttribute('data-tip') || target.getAttribute('title') || target.getAttribute('aria-label') || '';
    if (!text) return;
    if (target.hasAttribute('title')) {
      target.setAttribute('data-tip', text);
      target.removeAttribute('title');
    }
    iconTipEl.textContent = text;
    const rect = target.getBoundingClientRect();
    const topPos = rect.top > 42 ? (rect.top - 34) : (rect.bottom + 8);
    const leftPos = Math.max(70, Math.min(window.innerWidth - 70, rect.left + rect.width / 2));
    iconTipEl.style.top = topPos + 'px';
    iconTipEl.style.left = leftPos + 'px';
    iconTipEl.classList.add('show');
    clearTimeout(iconTipTimer);
    if (autoHideMs > 0) {
      iconTipTimer = setTimeout(() => iconTipEl.classList.remove('show'), autoHideMs);
    }
  }
  function hideIconTip() {
    clearTimeout(iconTipTimer);
    iconTipEl.classList.remove('show');
  }
  const tipSel = '.icon-btn[title], .icon-btn[data-tip], .post-vis-ico[title], .post-vis-ico[data-tip], .activity-pill[title], .activity-pill[data-tip]';
  document.addEventListener('mouseover', (e) => {
    const btn = e.target.closest(tipSel);
    if (btn) showIconTip(btn, 0);
  });
  document.addEventListener('mouseout', (e) => {
    const btn = e.target.closest(tipSel);
    if (btn) hideIconTip();
  });
  document.addEventListener('click', (e) => {
    const btn = e.target.closest(tipSel);
    if (btn) showIconTip(btn, 1600);
  }, true);
  document.addEventListener('touchstart', (e) => {
    const btn = e.target.closest(tipSel);
    if (btn) showIconTip(btn, 1700);
  }, { passive: true });

  const adminBase = () => state.adminBase || ((state.basePath || '') + '/admin');
  const apiUrl = () => (state.basePath || '') + '/admin/api.php';

  async function parseJsonSafe(res) {
    const raw = await res.text();
    const cleaned = raw.replace(/^\uFEFF/, '').trim();
    if (cleaned) {
      try {
        return JSON.parse(cleaned);
      } catch (_) {
        // Recover trailing valid JSON object if host/proxy prepended stray warning text
        const okIdx = cleaned.lastIndexOf('{"ok":');
        const objStart = okIdx !== -1 ? okIdx : cleaned.indexOf('{');
        const objEnd = cleaned.lastIndexOf('}');
        if (objStart !== -1 && objEnd > objStart) {
          try {
            return JSON.parse(cleaned.slice(objStart, objEnd + 1));
          } catch (__) {}
        }
      }
    }
    const plain = cleaned
      .replace(/<style[\s\S]*?<\/style>/gi, ' ')
      .replace(/<script[\s\S]*?<\/script>/gi, ' ')
      .replace(/<[^>]+>/g, ' ')
      .replace(/\s+/g, ' ')
      .trim()
      .slice(0, 180);
    throw new Error('Sunucu geçersiz yanıt döndürdü · HTTP ' + res.status + (plain ? ': ' + plain : '.'));
  }

  async function apiGet(action, params = {}) {
    const qs = new URLSearchParams({ action, blog_id: state.blogId, ...params });
    const res = await fetch(apiUrl() + '?' + qs.toString(), { credentials: 'same-origin' });
    const data = await parseJsonSafe(res);
    if (!data.ok) throw new Error(data.error || 'İşlem başarısız.');
    return data;
  }

  async function apiPost(action, payload = {}, isFormData = false) {
    let opts = { method: 'POST', credentials: 'same-origin' };
    if (isFormData) {
      payload.append('csrf', state.csrf);
      payload.append('blog_id', state.blogId);
      opts.body = payload;
    } else {
      opts.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': state.csrf };
      opts.body = JSON.stringify({ csrf: state.csrf, blog_id: state.blogId, ...payload });
    }
    const res = await fetch(apiUrl() + '?action=' + encodeURIComponent(action) + '&blog_id=' + state.blogId, opts);
    const data = await parseJsonSafe(res);
    if (!data.ok) throw new Error(data.error || 'İşlem başarısız.');
    return data;
  }

  function enhanceModalFooterIcons(container, onlyActionBtns = false) {
    if (!container) return;
    const sel = onlyActionBtns ? 'button.btn-orange, button.btn-outline' : 'button';
    container.querySelectorAll(sel).forEach((btn) => {
      if (btn.querySelector('svg')) return;
      const txt = (btn.textContent || '').trim().toLowerCase();
      if (/^(iptal|vazgeç|kapat)$/.test(txt)) {
        btn.insertAdjacentHTML('afterbegin', msIcon('close', 16));
      } else if (/^(sıfırla|varsayılana)/.test(txt)) {
        btn.insertAdjacentHTML('afterbegin', msIcon('undo', 16));
      } else if (/(kaydet|uygula|oluştur|ekle|güncelle|tamam|başlat|doğrula|onayla)/.test(txt)) {
        btn.insertAdjacentHTML('afterbegin', msIcon('check', 16));
      }
    });
  }

  if (typeof MutationObserver === 'function') {
    const modalBtnObs = new MutationObserver(() => {
      enhanceModalFooterIcons(modalFooter, false);
      enhanceModalFooterIcons(modalBody, true);
    });
    modalBtnObs.observe(modalFooter, { childList: true, subtree: true });
    modalBtnObs.observe(modalBody, { childList: true, subtree: true });
  }

  function openModal({ title, bodyHtml, footerHtml = '', wide = false }) {
    modalTitle.textContent = title;
    modalBody.innerHTML = bodyHtml;
    modalFooter.innerHTML = footerHtml;
    enhanceModalFooterIcons(modalFooter, false);
    enhanceModalFooterIcons(modalBody, true);
    modalDialog.classList.toggle('wide', wide);
    modalOverlay.classList.add('open');
  }
  function closeModal() {
    modalOverlay.classList.remove('open');
  }
  document.getElementById('modalCloseBtn').addEventListener('click', closeModal);
  modalOverlay.addEventListener('click', (e) => { if (e.target === modalOverlay) closeModal(); });

  // Drawer & Topbar Controls
  const drawerToggle = document.getElementById('drawerToggle');
  const drawerBackdrop = document.getElementById('drawerBackdrop');
  drawerToggle.addEventListener('click', () => {
    if (window.innerWidth <= 960) body.classList.toggle('drawer-mobile-open');
    else body.classList.toggle('drawer-collapsed');
  });
  drawerBackdrop.addEventListener('click', () => body.classList.remove('drawer-mobile-open'));

  // Account & Blog Switcher Dropdowns
  const accountBtn = document.getElementById('accountBtn');
  const accountMenu = document.getElementById('accountMenu');
  const blogSelectBtn = document.getElementById('blogSelectBtn');
  const blogDropdown = document.getElementById('blogDropdown');

  accountBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    blogDropdown.classList.remove('open');
    accountMenu.classList.toggle('open');
  });
  accountMenu.addEventListener('click', (e) => {
    e.stopPropagation();
  });
  blogSelectBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    accountMenu.classList.remove('open');
    blogDropdown.classList.toggle('open');
  });
  document.addEventListener('click', () => {
    accountMenu.classList.remove('open');
    blogDropdown.classList.remove('open');
  });

  // Global Search (with embedded Mobile Search icon toggle)
  const appbarEl = document.querySelector('.appbar');
  const appbarSearch = document.getElementById('appbarSearch');
  const globalSearch = document.getElementById('globalSearch');
  const clearSearchBtn = document.getElementById('clearSearchBtn');
  const mobileSearchToggle = document.getElementById('mobileSearchToggle');
  const mobileSearchClose = document.getElementById('mobileSearchClose');
  let searchDebounce = null;

  function syncMobileSearchIndicator() {
    if (mobileSearchToggle) {
      const isOpen = !!(appbarEl && appbarEl.classList.contains('mobile-search-open'));
      mobileSearchToggle.classList.toggle('accent', isOpen || !!state.searchQuery);
    }
  }
  function openMobileSearch() {
    if (!appbarEl) return;
    accountMenu.classList.remove('open');
    blogDropdown.classList.remove('open');
    appbarEl.classList.add('mobile-search-open');
    syncMobileSearchIndicator();
    setTimeout(() => { globalSearch.focus(); }, 20);
  }
  function closeMobileSearch() {
    if (!appbarEl) return;
    appbarEl.classList.remove('mobile-search-open');
    syncMobileSearchIndicator();
  }
  if (appbarSearch) {
    appbarSearch.addEventListener('click', (e) => {
      e.stopPropagation();
    });
  }
  if (mobileSearchToggle) {
    mobileSearchToggle.addEventListener('click', (e) => {
      e.stopPropagation();
      if (appbarEl && appbarEl.classList.contains('mobile-search-open')) {
        closeMobileSearch();
      } else {
        openMobileSearch();
      }
    });
  }
  if (mobileSearchClose) {
    mobileSearchClose.addEventListener('click', (e) => {
      e.stopPropagation();
      closeMobileSearch();
    });
  }
  document.addEventListener('click', () => {
    if (appbarEl && appbarEl.classList.contains('mobile-search-open')) {
      closeMobileSearch();
    }
  });
  globalSearch.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && appbarEl && appbarEl.classList.contains('mobile-search-open')) {
      closeMobileSearch();
    }
  });
  globalSearch.addEventListener('input', () => {
    state.searchQuery = globalSearch.value.trim();
    clearSearchBtn.style.display = state.searchQuery ? 'inline-flex' : 'none';
    syncMobileSearchIndicator();
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
      if (state.section !== 'posts' && state.section !== 'pages') {
        navigate('posts');
      } else {
        renderCurrentSection();
      }
    }, 260);
  });
  clearSearchBtn.addEventListener('click', () => {
    globalSearch.value = '';
    state.searchQuery = '';
    clearSearchBtn.style.display = 'none';
    syncMobileSearchIndicator();
    renderCurrentSection();
  });

  // Help Modal
  document.getElementById('helpBtn').addEventListener('click', () => {
    openModal({
      title: 'Yardım',
      bodyHtml: `
        <ul style="padding-left:18px;line-height:1.8;margin:0;">
          <li><strong>Yayınlar / Sayfalar:</strong> Zengin metin veya HTML görünümüyle yazın, atlama çizgisi, özel kalıcı bağlantı ve abonelere özel erişim ekleyin.</li>
          <li><strong>Yerleşim:</strong> Üstbilgi, gövde, kenar çubuğu ve altbilgi bileşenlerini ekleyin, düzenleyin, sıralayın veya kaldırın.</li>
          <li><strong>Tema:</strong> Yerleşik temalar veya kendi Blogger XML temanız arasında geçiş yapın, renkleri ve HTML/CSS kodunu düzenleyin.</li>
          <li><strong>İçe Aktarma ve Yedekleme:</strong> <em>Ayarlar → Blogu yönet</em> altından içeriklerinizi dışa/içe aktarabilirsiniz.</li>
        </ul>
      `,
      footerHtml: `<button class="btn-orange" id="helpCloseOk">Tamam</button>`
    });
    document.getElementById('helpCloseOk').onclick = closeModal;
  });

  // New Blog Modal with live domain + path preview
  document.getElementById('openNewBlogBtn').addEventListener('click', () => {
    blogDropdown.classList.remove('open');
    const cleanOrigin = (state.baseUrl || location.origin).replace(/\/$/, '');
    openModal({
      title: 'Yeni bir blog oluştur',
      bodyHtml: `
        <div class="field"><label>Başlık</label><input type="text" id="nbTitle" placeholder="Örn: Temalar" required></div>
        <div class="field">
          <label>Blog Adresi Yolu</label>
          <div style="display:flex;align-items:center;border:1px solid #dadce0;border-radius:6px;overflow:hidden;background:#fafafa;">
            <span style="padding:9px 10px;color:var(--muted);font-size:12.5px;white-space:nowrap;border-right:1px solid #eee;">${esc(cleanOrigin)}/</span>
            <input type="text" id="nbSlug" placeholder="temalar" style="border:0;border-radius:0;background:#fff;">
          </div>
          <small id="nbPreview" style="color:var(--muted);display:block;margin-top:6px;">Blog: ${esc(cleanOrigin)}/temalar &nbsp;·&nbsp; Panel: ${esc(cleanOrigin)}/temalar/admin</small>
        </div>
        <div class="field"><label>Açıklama</label><textarea id="nbDesc" rows="2"></textarea></div>
      `,
      footerHtml: `<button class="btn-outline" id="nbCancel">İptal</button><button class="btn-orange" id="nbSave">Oluştur</button>`
    });
    const toSlug = (s) => s.toLowerCase()
      .replace(/ç/g, 'c').replace(/ğ/g, 'g').replace(/ı/g, 'i').replace(/İ/g, 'i')
      .replace(/ö/g, 'o').replace(/ş/g, 's').replace(/ü/g, 'u')
      .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    const tIn = document.getElementById('nbTitle');
    const sIn = document.getElementById('nbSlug');
    const pv = document.getElementById('nbPreview');
    let slugTouched = false;
    const updatePv = () => {
      const sl = toSlug(sIn.value || tIn.value) || 'yeni-blog';
      pv.textContent = `Blog: ${cleanOrigin}/${sl}  ·  Panel: ${cleanOrigin}/${sl}/admin`;
    };
    tIn.oninput = () => { if (!slugTouched) sIn.value = toSlug(tIn.value); updatePv(); };
    sIn.oninput = () => { slugTouched = true; updatePv(); };
    document.getElementById('nbCancel').onclick = closeModal;
    document.getElementById('nbSave').onclick = async () => {
      try {
        const res = await apiPost('create_blog', {
          title: tIn.value,
          slug: sIn.value,
          description: document.getElementById('nbDesc').value
        });
        closeModal();
        toast('Yeni blog oluşturuldu!');
        location.href = res.admin_url || (adminBase() + '/posts');
      } catch (err) { toast(err.message); }
    };
  });

  // Clean Path Navigation (NO # hashbangs!)
  const VALID_SECTIONS = ['posts', 'activity', 'stats', 'comments', 'earnings', 'pages', 'layout', 'theme', 'settings', 'reading', 'trash'];
  function navigate(sec, pushUrl = true) {
    if (!VALID_SECTIONS.includes(sec)) sec = firstAllowedSection() || 'posts';
    if (state.user && !canAccessSection(sec)) {
      toast('Bu bölüme erişim yetkiniz bulunmuyor.');
      sec = firstAllowedSection();
      if (!sec) {
        state.section = '';
        renderCurrentSection();
        return;
      }
    }
    state.section = sec;
    if (pushUrl && window.history && history.pushState) {
      const targetUrl = adminBase() + '/' + sec;
      if (location.pathname !== targetUrl) {
        history.pushState({ section: sec }, '', targetUrl);
      }
    }
    document.querySelectorAll('#drawerNav .nav-item[data-section]').forEach((el) => {
      el.classList.toggle('active', el.dataset.section === sec);
    });
    body.classList.remove('drawer-mobile-open');
    renderCurrentSection();
  }

  document.querySelectorAll('#drawerNav a[data-section]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      navigate(el.dataset.section, true);
    });
  });
  document.querySelectorAll('a[data-nav]').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      accountMenu.classList.remove('open');
      const scrollTarget = el.dataset.scrollTarget || '';
      state.pendingScrollTarget = scrollTarget;
      navigate(el.dataset.nav, true);
    });
  });
  const myProfileBtn = document.getElementById('openMyProfileBtn');
  if (myProfileBtn) {
    myProfileBtn.addEventListener('click', () => {
      accountMenu.classList.remove('open');
      openMyProfileModal();
    });
  }
  const securityBtn = document.getElementById('openSecurityBtn');
  if (securityBtn) {
    securityBtn.addEventListener('click', () => {
      accountMenu.classList.remove('open');
      openSecurityModal('twofa');
    });
  }
  window.addEventListener('popstate', () => {
    const m = location.pathname.match(/\/admin\/([a-z]+)\/?$/);
    const sec = (m && VALID_SECTIONS.includes(m[1])) ? m[1] : 'posts';
    if (sec !== state.section) navigate(sec, false);
  });

  // Bootstrap initial state
  async function bootstrap() {
    try {
      const data = await apiGet('bootstrap');
      state.blog = data.blog;
      state.blogUrl = data.blog_url;
      if (data.admin_base) state.adminBase = data.admin_base;
      if (data.base_url) state.baseUrl = data.base_url;
      state.prettyUrlsActive = data.pretty_urls_active !== false;
      state.blogs = data.blogs;
      state.themes = data.themes;
      state.user = data.user;
      state.isAdmin = !!data.is_admin;
      state.authorPermissions = data.author_permissions || {};
      state.csrf = data.csrf;
      state.updateStatus = data.update_status || null;

      applyRoleVisibility();
      renderUpdateNavBadge();
      if (!canAccessSection(state.section)) {
        state.section = firstAllowedSection();
      }

      document.title = 'Blogger: ' + state.blog.title;
      document.getElementById('currentBlogTitle').textContent = state.blog.title;
      document.getElementById('viewBlogLink').href = state.blogUrl;
      document.getElementById('accViewBlog').href = state.blogUrl;
      const fabEl = document.getElementById('newPostFab');
      if (fabEl && canDo('section_posts')) fabEl.href = adminBase() + '/editor/yeni';
      else if (fabEl && canDo('section_pages')) fabEl.href = adminBase() + '/editor/yeni-sayfa';

      const badge = document.getElementById('pendingCommentsBadge');
      if (data.pending_comments > 0) {
        badge.textContent = data.pending_comments;
        badge.style.display = 'inline-block';
      } else {
        badge.style.display = 'none';
      }
      updateTrashBadge(parseInt(data.trash_count || 0, 10));

      // Render blog switcher dropdown with direct /{slug}/admin/posts links
      const dd = document.getElementById('blogDropdownList');
      dd.innerHTML = state.blogs.map((b) => `
        <button type="button" class="blog-dd-item ${parseInt(b.id, 10) === state.blogId ? 'active' : ''}" data-switch-url="${esc((b.admin_base || adminBase()) + '/' + state.section)}">
          <span>${esc(b.title)}</span>
          ${parseInt(b.id, 10) === state.blogId ? '<span>✓</span>' : ''}
        </button>
      `).join('');
      dd.querySelectorAll('[data-switch-url]').forEach((btn) => {
        btn.addEventListener('click', () => {
          location.href = btn.dataset.switchUrl;
        });
      });

      document.querySelectorAll('#drawerNav .nav-item[data-section]').forEach((el) => {
        el.classList.toggle('active', el.dataset.section === state.section);
      });
      renderTwofaPolicyBanner();
      renderCurrentSection();
      maybeAutoCheckUpdates();
    } catch (err) {
      ws.innerHTML = `<div class="card card-pad">Yükleme hatası: ${esc(err.message)}</div>`;
    }
  }

  function updateTrashBadge(count) {
    state.trashCount = Math.max(0, parseInt(count || 0, 10) || 0);
    const el = document.getElementById('trashCountBadge');
    if (!el) return;
    if (state.trashCount > 0) {
      el.textContent = state.trashCount;
      el.style.display = 'inline-block';
    } else {
      el.style.display = 'none';
    }
  }

  function renderUpdateNavBadge() {
    const el = document.getElementById('settingsUpdateBadge');
    if (!el) return;
    const hasUpd = !!(isAdminUser() && state.updateStatus && state.updateStatus.last_result && state.updateStatus.last_result.has_update);
    el.style.display = hasUpd ? 'inline-block' : 'none';
  }

  async function maybeAutoCheckUpdates() {
    if (!isAdminUser() || state.updateAutoChecked) return;
    state.updateAutoChecked = true;
    const st = state.updateStatus;
    if (st && st.last_checked_at) {
      const ageMs = Date.now() - Date.parse(st.last_checked_at);
      if (!Number.isNaN(ageMs) && ageMs >= 0 && ageMs < 6 * 3600 * 1000) return;
    }
    try {
      const res = await apiPost('check_updates', { force: 0 });
      if (res && res.ok) {
        state.updateStatus = res;
        renderUpdateNavBadge();
        if (state.section === 'settings') renderSettingsSection();
      }
    } catch (_) {
      // Silent background check failure
    }
  }

  function renderTwofaPolicyBanner() {
    const old = document.getElementById('twofaPolicyBanner');
    if (old) old.remove();
    const s = (state.blog && state.blog.settings_arr) ? state.blog.settings_arr : {};
    const need2fa = !!parseInt(s.require_2fa_all || 0, 10) && state.user && !parseInt(state.user.totp_enabled || 0, 10);
    if (!need2fa) return;
    const appbarRight = document.querySelector('.appbar-right');
    if (!appbarRight) return;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'twofaPolicyBanner';
    btn.className = 'icon-btn sec-policy-alert-btn';
    btn.title = '2FA zorunlu — Etkinleştirmek için tıklayın';
    btn.setAttribute('aria-label', 'İki faktörlü doğrulama zorunlu');
    btn.innerHTML = `${msIcon('report', 21)}<span class="sec-policy-dot"></span>`;
    btn.onclick = () => openSecurityModal('twofa');
    const helpBtn = document.getElementById('helpBtn');
    if (helpBtn && helpBtn.parentNode === appbarRight) {
      appbarRight.insertBefore(btn, helpBtn);
    } else {
      appbarRight.prepend(btn);
    }
  }

  function renderCurrentSection() {
    if (state.user && (!state.section || !canAccessSection(state.section))) {
      ws.innerHTML = `<div class="card card-pad" style="text-align:center;color:var(--muted);padding:48px 20px;">
        <div style="opacity:.45;margin-bottom:8px;">${msIcon('shield', 38)}</div>
        <div style="font-size:15px;font-weight:500;color:var(--text);margin-bottom:4px;">Erişim Yetkisi Bulunmuyor</div>
        <div style="font-size:13px;">Bu hesap için açılmış bir yönetim menüsü bulunmuyor. Yetki almak için blog yöneticisine başvurun.</div>
      </div>`;
      return;
    }
    switch (state.section) {
      case 'posts': return renderPostsSection('post');
      case 'pages': return renderPostsSection('page');
      case 'activity': return renderActivitySection();
      case 'stats': return renderStatsSection();
      case 'comments': return renderCommentsSection();
      case 'earnings': return renderEarningsSection();
      case 'layout': return renderLayoutSection();
      case 'theme': return renderThemeSection();
      case 'settings': return renderSettingsSection();
      case 'reading': return renderReadingSection();
      case 'trash': return renderTrashSection();
      default: return renderPostsSection('post');
    }
  }

  // ==================== 1. POSTS & PAGES ====================
  async function renderPostsSection(type) {
    ws.innerHTML = '<div class="loading-state">Yükleniyor...</div>';
    state.selectedPosts.clear();
    const isPage = type === 'page';
    try {
      const data = await apiGet('list_posts', {
        type,
        status: state.postStatusFilter,
        label: isPage ? '' : state.postCategoryFilter,
        q: state.searchQuery
      });
      const counts = data.counts;
      const labelsMap = (!isPage && data.labels && typeof data.labels === 'object') ? data.labels : {};
      const labelEntries = Object.entries(labelsMap);
      const isTrashView = state.postStatusFilter === 'trash';
      const statusNames = {
        all: `Tümü · ${counts.all}`,
        published: `Yayınlananlar · ${counts.published}`,
        unlisted: `Liste Dışı · ${counts.unlisted || 0}`,
        draft: `Taslaklar · ${counts.draft}`,
        scheduled: `Planlananlar · ${counts.scheduled}`,
        trash: `Çöp Kutusu · ${counts.trash || 0}`
      };
      const activeFilterText = statusNames[state.postStatusFilter] || statusNames.all;

      ws.innerHTML = `
        <div class="section-toolbar posts-toolbar">
          <div class="toolbar-left" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0;">
            <button type="button" class="btn-outline" id="postFilterBtn" title="Durum ve kategori filtresi">
              ${msIcon('filter_list', 16)}
              <span>${esc(activeFilterText)}</span>
              ${msIcon('arrow_drop_down', 18)}
            </button>
            ${(!isPage && state.postCategoryFilter) ? `
              <span class="chip-label" style="display:inline-flex;align-items:center;gap:6px;padding:5px 10px;background:#fef0e6;color:#d84315;font-size:12.5px;max-width:100%;">
                ${msIcon('label', 14)} <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(state.postCategoryFilter)}</span>
                <button type="button" id="clearCatFilterBtn" title="Kategori filtresini temizle" style="border:0;background:none;cursor:pointer;color:inherit;font-weight:700;padding:0 2px;font-size:14px;line-height:1;">×</button>
              </span>` : ''}
          </div>
          <div class="toolbar-right">
            ${data.posts.length > 0 ? `<button type="button" class="btn-outline" id="toggleManageBtn">${msIcon('checklist', 16)} Yönet</button>` : ''}
            <a class="btn-orange" href="${adminBase()}/editor/${isPage ? 'yeni-sayfa' : 'yeni'}">${msIcon('add', 17)} ${isPage ? 'Yeni Sayfa' : 'Yeni Yayın'}</a>
          </div>
        </div>
        <div class="filter-menu-pop" id="postFilterMenu">
          <div class="filter-menu-head">Durum</div>
          <button type="button" class="filter-menu-item ${state.postStatusFilter === 'all' ? 'active' : ''}" data-fstatus="all">
            <span class="filter-menu-item-l">${msIcon('article', 16)} Tümü</span><small>${counts.all}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.postStatusFilter === 'published' ? 'active' : ''}" data-fstatus="published">
            <span class="filter-menu-item-l">${msIcon('publish', 16)} Yayınlananlar</span><small>${counts.published}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.postStatusFilter === 'unlisted' ? 'active' : ''}" data-fstatus="unlisted">
            <span class="filter-menu-item-l">${msIcon('link_off', 16)} Liste Dışı</span><small>${counts.unlisted || 0}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.postStatusFilter === 'draft' ? 'active' : ''}" data-fstatus="draft">
            <span class="filter-menu-item-l">${msIcon('draft', 16)} Taslaklar</span><small>${counts.draft}</small>
          </button>
          ${!isPage ? `
          <button type="button" class="filter-menu-item ${state.postStatusFilter === 'scheduled' ? 'active' : ''}" data-fstatus="scheduled">
            <span class="filter-menu-item-l">${msIcon('schedule', 16)} Planlananlar</span><small>${counts.scheduled}</small>
          </button>
          ` : ''}
          <button type="button" class="filter-menu-item ${state.postStatusFilter === 'trash' ? 'active' : ''}" data-fstatus="trash">
            <span class="filter-menu-item-l">${msIcon('delete', 16)} Çöp Kutusu</span><small>${counts.trash || 0}</small>
          </button>
          ${(!isPage && labelEntries.length > 0) ? `
            <div class="filter-menu-head" style="margin-top:6px;border-top:1px solid var(--border-light);padding-top:8px;">Kategoriler</div>
            <button type="button" class="filter-menu-item ${!state.postCategoryFilter ? 'active' : ''}" data-fcat="">
              <span class="filter-menu-item-l">${msIcon('label', 15)} Tüm Kategoriler</span>
            </button>
            ${labelEntries.map(([catName, catCnt]) => `
              <button type="button" class="filter-menu-item ${state.postCategoryFilter === catName ? 'active' : ''}" data-fcat="${esc(catName)}">
                <span class="filter-menu-item-l">${msIcon('label', 15)} ${esc(catName)}</span><small>${catCnt}</small>
              </button>
            `).join('')}
          ` : ''}
        </div>

        <div class="bulk-bar" id="bulkBar">
          <div class="bulk-bar-left">
            <input type="checkbox" id="bulkSelectAll" title="Tümünü seç">
            <span id="bulkCount">0 seçili</span>
          </div>
          <div class="bulk-bar-actions">
            ${isTrashView ? `
              <button type="button" class="icon-btn sm" id="bulkRestoreBtn" title="Geri yükle" disabled>${msIcon('restore_from_trash', 18)}</button>
              <button type="button" class="icon-btn sm danger" id="bulkPurgeBtn" title="Kalıcı olarak sil" disabled>${msIcon('delete', 18)}</button>
            ` : `
              <button type="button" class="icon-btn sm" id="bulkPubBtn" title="Yayınla" disabled>${msIcon('publish', 18)}</button>
              <button type="button" class="icon-btn sm" id="bulkUnlistBtn" title="Liste dışı yap" disabled>${msIcon('link_off', 18)}</button>
              <button type="button" class="icon-btn sm" id="bulkDraftBtn" title="Taslağa döndür" disabled>${msIcon('draft', 18)}</button>
              ${!isPage ? `<button type="button" class="icon-btn sm" id="bulkLabelBtn" title="Kategori uygula" disabled>${msIcon('label', 18)}</button>` : ''}
              <button type="button" class="icon-btn sm danger" id="bulkDelBtn" title="Çöp kutusuna taşı" disabled>${msIcon('delete', 18)}</button>
            `}
            <button type="button" class="icon-btn sm" id="bulkClearBtn" title="Yönetimi kapat">${msIcon('close', 18)}</button>
          </div>
        </div>

        <div class="post-list" id="postList">
          ${data.posts.length === 0 ? `
            <div class="card card-pad" style="text-align:center;color:var(--muted);padding:40px 20px;">
              <p style="font-size:14px;margin:0 0 12px;">${isTrashView ? `Çöp kutusunda ${isPage ? 'sayfa' : 'yayın'} bulunmuyor.` : (state.postCategoryFilter ? `"${esc(state.postCategoryFilter)}" kategorisinde yayın bulunamadı.` : `Henüz ${isPage ? 'sayfa' : 'yayın'} yok.`)}</p>
              ${!isTrashView ? `<a class="btn-orange" href="${adminBase()}/editor/${isPage ? 'yeni-sayfa' : 'yeni'}">${msIcon('add', 17)} ${isPage ? 'Yeni Sayfa' : 'Yeni Yayın'}</a>` : ''}
            </div>
          ` : data.posts.map((p) => {
            const stText = p.status === 'trash' ? 'Çöp Kutusu' : (p.status === 'published' ? 'Yayınlandı' : (p.status === 'unlisted' ? 'Liste Dışı' : (p.status === 'scheduled' ? 'Planlandı' : 'Taslak')));
            const stClass = 'status-' + p.status;
            const thumbHtml = p.thumb
              ? `<img src="${esc(p.thumb)}" alt="">${p.is_yt_thumb ? '<span class="yt-thumb-dot" aria-hidden="true"><svg viewBox="0 0 24 24" width="11" height="11"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></span>' : ''}`
              : `<span>${esc((p.title || 'B').charAt(0).toUpperCase())}</span>`;
            const editorUrl = `${adminBase()}/editor/?id=${p.id}`;
            const catsHtml = (!isPage && Array.isArray(p.labels_arr) && p.labels_arr.length)
              ? p.labels_arr.map((cat) => `<button type="button" class="chip-label clickable" data-filter-cat="${esc(cat)}">${esc(cat)}</button>`).join('')
              : '';
            const isDirectView = p.status === 'published' || p.status === 'unlisted';
            const rowIsTrash = p.status === 'trash';
            return `
              <div class="post-row" data-id="${p.id}">
                <input type="checkbox" class="post-chk" value="${p.id}">
                ${rowIsTrash
                  ? `<div class="post-thumb">${thumbHtml}</div>`
                  : `<a class="post-thumb" href="${editorUrl}">${thumbHtml}</a>`}
                <div class="post-main">
                  ${rowIsTrash
                    ? `<span class="post-row-title" style="cursor:default;">${esc(p.title || 'Başlıksız')}</span>`
                    : `<a class="post-row-title" href="${editorUrl}">${esc(p.title || 'Başlıksız')}</a>`}
                  <div class="post-row-sub">
                    ${p.status === 'unlisted'
                      ? `<span class="post-vis-ico unlisted" title="Liste Dışı" aria-label="Liste Dışı">${msIcon('link_off', 14)}</span>`
                      : `<span class="${stClass}">${stText}</span>`}
                    ${parseInt(p.subscribers_only || 0, 10)
                      ? `<span class="post-vis-ico sub-only" title="Abonelere Özel" aria-label="Abonelere Özel">${msIcon('lock', 14)}</span>` : ''}
                    <span>•</span>
                    <span>${rowIsTrash ? 'Silinme: ' : ''}${esc(p.date_formatted)}</span>
                    ${catsHtml}
                  </div>
                </div>
                <div class="post-row-right">
                  ${!rowIsTrash ? `
                  <div class="post-metrics">
                    <span title="Yorumlar">${msIcon('comment', 16)} ${p.comment_count}</span>
                    <span title="Görüntüleme">${msIcon('bar_chart', 16)} ${p.views}</span>
                  </div>` : ''}
                  <div class="post-actions">
                    ${rowIsTrash ? `
                      <button class="icon-btn sm" data-restore-post="${p.id}" title="Geri yükle">${msIcon('restore_from_trash', 18)}</button>
                      <button class="icon-btn sm danger" data-purge-post="${p.id}" title="Kalıcı olarak sil">${msIcon('delete', 18)}</button>
                    ` : `
                      ${p.status === 'published' && !isPage
                        ? `<button class="icon-btn sm" data-send-mail="${p.id}" title="Abonelere gönder">${msIcon('send', 18)}</button>` : ''}
                      ${p.status === 'unlisted'
                        ? `<button class="icon-btn sm" data-copy-link="${esc(p.url)}" title="Doğrudan bağlantıyı kopyala">${msIcon('content_copy', 17)}</button>` : ''}
                      ${p.status === 'published'
                        ? `<button class="icon-btn sm" data-op="draft" data-id="${p.id}" title="Taslağa döndür">${msIcon('draft', 18)}</button>`
                        : `<button class="icon-btn sm" data-op="publish" data-id="${p.id}" title="Herkese açık yayınla">${msIcon('publish', 18)}</button>`}
                      <a class="icon-btn sm" href="${isDirectView ? esc(p.url) : adminBase() + '/preview/?post_id=' + p.id}" target="_blank" title="Görüntüle">${msIcon('visibility', 18)}</a>
                      <button class="icon-btn sm danger" data-op="delete" data-id="${p.id}" title="Çöp kutusuna taşı">${msIcon('delete', 18)}</button>
                    `}
                  </div>
                </div>
              </div>
            `;
          }).join('')}
        </div>
      `;

      const filterBtn = document.getElementById('postFilterBtn');
      const filterMenu = document.getElementById('postFilterMenu');
      if (filterBtn && filterMenu) {
        const closeFilterMenu = () => filterMenu.classList.remove('open');
        filterBtn.onclick = (e) => {
          e.stopPropagation();
          const willOpen = !filterMenu.classList.contains('open');
          closeFilterMenu();
          if (willOpen) {
            const r = filterBtn.getBoundingClientRect();
            filterMenu.style.top = (r.bottom + 6) + 'px';
            filterMenu.style.left = Math.min(window.innerWidth - 240, Math.max(12, r.left)) + 'px';
            filterMenu.classList.add('open');
          }
        };
        document.addEventListener('click', closeFilterMenu, { once: false });
        filterMenu.querySelectorAll('[data-fstatus]').forEach((b) => {
          b.onclick = () => {
            state.postStatusFilter = b.dataset.fstatus;
            closeFilterMenu();
            renderPostsSection(type);
          };
        });
        filterMenu.querySelectorAll('[data-fcat]').forEach((b) => {
          b.onclick = () => {
            state.postCategoryFilter = b.dataset.fcat || '';
            closeFilterMenu();
            renderPostsSection(type);
          };
        });
      }
      const clearCatBtn = document.getElementById('clearCatFilterBtn');
      if (clearCatBtn) {
        clearCatBtn.onclick = () => {
          state.postCategoryFilter = '';
          renderPostsSection(type);
        };
      }
      ws.querySelectorAll('[data-filter-cat]').forEach((btn) => {
        btn.onclick = (e) => {
          e.stopPropagation();
          state.postCategoryFilter = btn.dataset.filterCat || '';
          renderPostsSection(type);
        };
      });
      ws.querySelectorAll('[data-copy-link]').forEach((btn) => {
        btn.onclick = async () => {
          const url = btn.dataset.copyLink || '';
          try {
            await navigator.clipboard.writeText(url);
            toast('Liste dışı bağlantı kopyalandı.');
          } catch (_) {
            prompt('Liste dışı yayın bağlantısı:', url);
          }
        };
      });
      const impTop = document.getElementById('openImporterTopBtn');
      if (impTop) impTop.onclick = () => openImporterModal(() => renderPostsSection(type));

      const postListEl = document.getElementById('postList');
      const manageBtn = document.getElementById('toggleManageBtn');
      const allChks = Array.from(ws.querySelectorAll('.post-chk'));
      const selAllChk = document.getElementById('bulkSelectAll');
      const bulkActionBtns = ['bulkPubBtn', 'bulkUnlistBtn', 'bulkDraftBtn', 'bulkLabelBtn', 'bulkDelBtn', 'bulkRestoreBtn', 'bulkPurgeBtn']
        .map((id) => document.getElementById(id))
        .filter(Boolean);
      let manageMode = false;

      const updateBulkBar = () => {
        const bar = document.getElementById('bulkBar');
        const selCount = state.selectedPosts.size;
        bar.classList.toggle('show', manageMode);
        if (postListEl) postListEl.classList.toggle('managing', manageMode);
        document.getElementById('bulkCount').textContent = selCount + ' seçili';
        if (selAllChk) selAllChk.checked = allChks.length > 0 && selCount === allChks.length;
        bulkActionBtns.forEach((b) => { b.disabled = selCount === 0; });
        if (manageBtn) {
          manageBtn.classList.toggle('active-manage', manageMode);
          manageBtn.innerHTML = manageMode ? `${msIcon('close', 16)} Kapat` : `${msIcon('checklist', 16)} Yönet`;
        }
        allChks.forEach((chk) => {
          const row = chk.closest('.post-row');
          if (row) row.classList.toggle('selected', chk.checked);
        });
      };

      const setManageMode = (on) => {
        manageMode = !!on;
        if (!manageMode) {
          state.selectedPosts.clear();
          allChks.forEach((chk) => { chk.checked = false; });
        }
        updateBulkBar();
      };

      if (manageBtn) {
        manageBtn.onclick = () => setManageMode(!manageMode);
      }

      allChks.forEach((chk) => {
        chk.onchange = () => {
          const id = parseInt(chk.value, 10);
          if (chk.checked) state.selectedPosts.add(id);
          else state.selectedPosts.delete(id);
          updateBulkBar();
        };
      });
      if (selAllChk) {
        selAllChk.onchange = () => {
          state.selectedPosts.clear();
          allChks.forEach((chk) => {
            chk.checked = selAllChk.checked;
            if (selAllChk.checked) state.selectedPosts.add(parseInt(chk.value, 10));
          });
          updateBulkBar();
        };
      }
      const bClear = document.getElementById('bulkClearBtn');
      if (bClear) bClear.onclick = () => setManageMode(false);

      const runBulk = async (op, extra = {}) => {
        const ids = Array.from(state.selectedPosts);
        if (!ids.length) return;
        if (op === 'delete' && !confirm(ids.length + ' öğeyi çöp kutusuna taşımak istiyor musunuz?')) return;
        try {
          await apiPost('bulk_posts', { ids, op, ...extra });
          if (op === 'delete') {
            updateTrashBadge((state.trashCount || 0) + ids.length);
            toast(ids.length + ' öğe çöp kutusuna taşındı.');
          } else {
            toast('İşlem tamamlandı.');
          }
          renderPostsSection(type);
        } catch (err) { toast(err.message); }
      };
      const bPub = document.getElementById('bulkPubBtn');
      const bUnl = document.getElementById('bulkUnlistBtn');
      const bDrf = document.getElementById('bulkDraftBtn');
      const bDel = document.getElementById('bulkDelBtn');
      const bRes = document.getElementById('bulkRestoreBtn');
      const bPrg = document.getElementById('bulkPurgeBtn');
      if (bPub) bPub.onclick = () => runBulk('publish');
      if (bUnl) bUnl.onclick = () => runBulk('unlisted');
      if (bDrf) bDrf.onclick = () => runBulk('draft');
      if (bDel) bDel.onclick = () => runBulk('delete');
      if (bRes) {
        bRes.onclick = async () => {
          const ids = Array.from(state.selectedPosts);
          if (!ids.length) return;
          try {
            const res = await apiPost('trash_restore', { items: ids.map((id) => ({ kind: type, id })) });
            updateTrashBadge(Math.max(0, (state.trashCount || 0) - (res.restored || ids.length)));
            toast(`${res.restored || ids.length} öğe geri yüklendi.`);
            renderPostsSection(type);
          } catch (err) { toast(err.message); }
        };
      }
      if (bPrg) {
        bPrg.onclick = async () => {
          const ids = Array.from(state.selectedPosts);
          if (!ids.length) return;
          if (!confirm(`${ids.length} öğeyi kalıcı olarak silmek istiyor musunuz? Bu işlem geri alınamaz.`)) return;
          try {
            const res = await apiPost('trash_delete_permanent', { items: ids.map((id) => ({ kind: type, id })) });
            updateTrashBadge(Math.max(0, (state.trashCount || 0) - (res.deleted || ids.length)));
            toast(`${res.deleted || ids.length} öğe kalıcı olarak silindi.`);
            renderPostsSection(type);
          } catch (err) { toast(err.message); }
        };
      }
      const bulkLblBtn = document.getElementById('bulkLabelBtn');
      if (bulkLblBtn) {
        bulkLblBtn.onclick = () => {
          const selCount = state.selectedPosts.size;
          if (!selCount) return;
          openModal({
            title: `Kategori Uygula · ${selCount} Yayın`,
            bodyHtml: `
              <div class="field">
                <label>Kategori Adı</label>
                <input type="text" id="bulkCatInput" placeholder="Örn: Teknoloji, Rehber">
              </div>
              ${labelEntries.length ? `
              <div class="field">
                <label>Mevcut Kategoriler</label>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                  ${labelEntries.map(([cn]) => `<button type="button" class="chip-label clickable" data-pick-bcat="${esc(cn)}">${esc(cn)}</button>`).join('')}
                </div>
              </div>` : ''}
            `,
            footerHtml: `<button type="button" class="btn-outline" id="bcCancel">İptal</button><button type="button" class="btn-outline" id="bcRemove">Kaldır</button><button type="button" class="btn-orange" id="bcAdd">Ekle</button>`
          });
          const inp = document.getElementById('bulkCatInput');
          modalBody.querySelectorAll('[data-pick-bcat]').forEach((c) => {
            c.onclick = () => { inp.value = c.dataset.pickBcat; };
          });
          document.getElementById('bcCancel').onclick = closeModal;
          document.getElementById('bcAdd').onclick = async () => {
            const val = inp.value.trim();
            if (!val) { toast('Kategori adı girin.'); return; }
            closeModal();
            await runBulk('add_label', { label: val });
          };
          document.getElementById('bcRemove').onclick = async () => {
            const val = inp.value.trim();
            if (!val) { toast('Kategori adı girin.'); return; }
            closeModal();
            await runBulk('remove_label', { label: val });
          };
        };
      }

      ws.querySelectorAll('.post-actions button[data-send-mail]').forEach((btn) => {
        btn.onclick = async () => {
          const pid = parseInt(btn.dataset.sendMail, 10);
          if (!confirm('Bu yayın tüm aktif e-posta abonelerine gönderilsin mi?')) return;
          try {
            toast('E-postalar gönderiliyor...');
            const r = await apiPost('send_newsletter_post', { post_id: pid });
            toast(`E-posta gönderildi: ${r.sent}/${r.total} başarılı${r.failed ? `, ${r.failed} hatalı` : ''}`);
          } catch (err) { toast('E-posta hatası: ' + err.message); }
        };
      });
      ws.querySelectorAll('.post-actions button[data-restore-post]').forEach((btn) => {
        btn.onclick = async () => {
          const id = parseInt(btn.dataset.restorePost, 10);
          try {
            await apiPost('trash_restore', { kind: type, id });
            updateTrashBadge(Math.max(0, (state.trashCount || 0) - 1));
            toast('Öğe geri yüklendi.');
            renderPostsSection(type);
          } catch (err) { toast(err.message); }
        };
      });
      ws.querySelectorAll('.post-actions button[data-purge-post]').forEach((btn) => {
        btn.onclick = async () => {
          const id = parseInt(btn.dataset.purgePost, 10);
          if (!confirm('Bu öğe kalıcı olarak silinsin mi? Bu işlem geri alınamaz.')) return;
          try {
            await apiPost('trash_delete_permanent', { kind: type, id });
            updateTrashBadge(Math.max(0, (state.trashCount || 0) - 1));
            toast('Öğe kalıcı olarak silindi.');
            renderPostsSection(type);
          } catch (err) { toast(err.message); }
        };
      });
      ws.querySelectorAll('.post-actions button[data-op]').forEach((btn) => {
        btn.onclick = async () => {
          const id = parseInt(btn.dataset.id, 10);
          const op = btn.dataset.op;
          if (op === 'delete' && !confirm('Bu öğeyi çöp kutusuna taşımak istiyor musunuz?')) return;
          try {
            await apiPost('bulk_posts', { ids: [id], op });
            if (op === 'delete') updateTrashBadge((state.trashCount || 0) + 1);
            const msgMap = { delete: 'Çöp kutusuna taşındı.', publish: 'Yayınlandı.', unlisted: 'Liste dışı yapıldı.', draft: 'Taslağa döndürüldü.' };
            toast(msgMap[op] || 'Güncellendi.');
            renderPostsSection(type);
          } catch (err) { toast(err.message); }
        };
      });
    } catch (err) {
      ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`;
    }
  }

  // ==================== 2. STATS (WITH INTERACTIVE SVG CHART) ====================
  async function renderStatsSection() {
    ws.innerHTML = '<div class="loading-state">İstatistikler hesaplanıyor...</div>';
    try {
      const data = await apiGet('stats', { range: state.statsRange });
      const st = data.stats;

      // Build responsive SVG Area/Line Chart
      const series = st.series || [];
      const W = 760, H = 220, PAD = 34;
      const maxVal = Math.max(5, ...series.map((s) => s.views));
      const pts = series.map((s, idx) => {
        const x = series.length <= 1 ? W / 2 : PAD + (idx / (series.length - 1)) * (W - PAD * 2);
        const y = H - PAD - (s.views / maxVal) * (H - PAD * 2);
        return { ...s, x, y };
      });
      const linePath = pts.map((p, i) => (i === 0 ? 'M' : 'L') + p.x.toFixed(1) + ',' + p.y.toFixed(1)).join(' ');
      const areaPath = pts.length ? `${linePath} L${pts[pts.length - 1].x.toFixed(1)},${H - PAD} L${pts[0].x.toFixed(1)},${H - PAD} Z` : '';

      const renderBars = (items, titleKey, countKey) => {
        if (!items || !items.length) return '<p style="color:var(--muted)">Henüz veri yok.</p>';
        const top = Math.max(1, ...items.map((x) => parseInt(x[countKey], 10) || 0));
        return items.map((it) => {
          const val = parseInt(it[countKey], 10) || 0;
          const pct = Math.max(4, Math.round((val / top) * 100));
          return `
            <div class="bar-row">
              <div class="bar-row-head">
                <span class="bar-row-title">${esc(it[titleKey] || 'Bilinmiyor')}</span>
                <strong>${val}</strong>
              </div>
              <div class="bar-track"><div class="bar-fill" style="width:${pct}%"></div></div>
            </div>
          `;
        }).join('');
      };

      ws.innerHTML = `
        <div class="section-toolbar">
          <div class="toolbar-left">
            <h2 style="margin:0;font-weight:400;">İstatistikler</h2>
          </div>
          <div class="toolbar-right">
            <select class="select-pill" id="statsRangeSelect">
              <option value="today" ${state.statsRange === 'today' ? 'selected' : ''}>Bugün</option>
              <option value="24h" ${state.statsRange === '24h' ? 'selected' : ''}>Son 24 saat</option>
              <option value="7d" ${state.statsRange === '7d' ? 'selected' : ''}>Son 7 gün</option>
              <option value="30d" ${state.statsRange === '30d' ? 'selected' : ''}>Son 30 gün</option>
              <option value="3m" ${state.statsRange === '3m' ? 'selected' : ''}>Son 3 ay</option>
              <option value="12m" ${state.statsRange === '12m' ? 'selected' : ''}>Son 12 ay</option>
              <option value="all" ${state.statsRange === 'all' ? 'selected' : ''}>Tüm zamanlar</option>
            </select>
            <button type="button" class="btn-outline btn-sm" id="resetStatsBtn">${msIcon('history', 16)} Sıfırla</button>
          </div>
        </div>

        <div class="stats-summary-grid">
          <div class="stat-kpi"><div class="stat-kpi-label">Tüm zamanlar</div><div class="stat-kpi-val">${st.all_time}</div></div>
          <div class="stat-kpi"><div class="stat-kpi-label">Bugün</div><div class="stat-kpi-val">${st.today}</div></div>
          <div class="stat-kpi"><div class="stat-kpi-label">Dün</div><div class="stat-kpi-val">${st.yesterday}</div></div>
          <div class="stat-kpi"><div class="stat-kpi-label">Bu ay</div><div class="stat-kpi-val">${st.this_month}</div></div>
        </div>

        <div class="card card-pad">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <div><strong>Sayfa Görüntülemeleri</strong> <span style="color:var(--muted);margin-left:8px;">· ${st.range_views} görüntüleme</span></div>
            <div style="font-size:12.5px;color:var(--muted);">${st.posts_count} Yayın · ${st.comments_count} Yorum</div>
          </div>
          <div class="chart-wrap">
            <svg viewBox="0 0 ${W} ${H}" style="width:100%;height:auto;max-height:240px;">
              <line x1="${PAD}" y1="${H - PAD}" x2="${W - PAD}" y2="${H - PAD}" stroke="#e0e0e0" />
              <line x1="${PAD}" y1="${PAD}" x2="${W - PAD}" y2="${PAD}" stroke="#f1f3f4" stroke-dasharray="4" />
              <path d="${areaPath}" fill="rgba(255,87,34,0.14)" />
              <path d="${linePath}" fill="none" stroke="#ff5722" stroke-width="2.5" stroke-linejoin="round" />
              ${pts.map((p, i) => `
                <circle cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="4" fill="#ff5722"><title>${esc(p.label)}: ${p.views} görüntüleme</title></circle>
                ${(series.length <= 10 || i % Math.ceil(series.length / 7) === 0 || i === series.length - 1)
                  ? `<text x="${p.x.toFixed(1)}" y="${H - 10}" text-anchor="middle" font-size="11" fill="#5f6368">${esc(p.label.split(' ').slice(0, 2).join(' '))}</text>` : ''}
              `).join('')}
              <text x="6" y="${PAD + 4}" font-size="11" fill="#5f6368">${maxVal}</text>
              <text x="6" y="${H - PAD + 4}" font-size="11" fill="#5f6368">0</text>
            </svg>
          </div>
        </div>

        <div class="stats-two-col">
          <div class="card card-pad">
            <h3 style="margin:0 0 14px;font-size:15px;">En Çok Okunan Yayınlar</h3>
            ${renderBars(st.top_posts, 'title', 'views')}
          </div>
          <div class="card card-pad">
            <h3 style="margin:0 0 14px;font-size:15px;">Yönlendiren Kaynaklar</h3>
            ${renderBars(st.referrers, 'referrer', 'cnt')}
          </div>
          <div class="card card-pad">
            <h3 style="margin:0 0 14px;font-size:15px;">Tarayıcılar</h3>
            ${renderBars(st.browsers, 'browser', 'cnt')}
          </div>
          <div class="card card-pad">
            <h3 style="margin:0 0 14px;font-size:15px;">İşletim Sistemleri</h3>
            ${renderBars(st.oses, 'os', 'cnt')}
          </div>
        </div>

        <div class="card card-pad" style="margin-top:18px;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:10px;">
            <h3 style="margin:0;font-size:15px;">Son Etkinlik</h3>
            <button type="button" class="btn-outline btn-sm" id="statsGoActivityBtn">Tümünü Gör →</button>
          </div>
          ${(st.recent_activity && st.recent_activity.length)
            ? `<div class="activity-list">${st.recent_activity.map(renderActivityRow).join('')}</div>`
            : '<p style="color:var(--muted);margin:0;">Henüz etkinlik kaydı bulunmuyor.</p>'}
        </div>
      `;

      document.getElementById('statsRangeSelect').onchange = (e) => {
        state.statsRange = e.target.value;
        renderStatsSection();
      };
      const goActBtn = document.getElementById('statsGoActivityBtn');
      if (goActBtn) goActBtn.onclick = () => navigate('activity', true);
      document.getElementById('resetStatsBtn').onclick = async () => {
        if (!confirm('Tüm ziyaret ve görüntüleme istatistikleri sıfırlansın mı? Bu işlemden sonra yalnızca gerçek ziyaretler sayılacaktır.')) return;
        try {
          await apiPost('reset_stats', {});
          toast('İstatistikler sıfırlandı.');
          renderStatsSection();
        } catch (err) { toast(err.message); }
      };
    } catch (err) {
      ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`;
    }
  }

  function renderActivityRow(ev) {
    const cat = ev.category || 'system';
    const icoMap = {
      post: 'article',
      comment: 'comment',
      subscriber: 'mail',
      visit: 'visibility',
      author: 'group',
      system: 'history'
    };
    const titleHtml = ev.url
      ? `<a href="${esc(ev.url)}"${String(ev.url).includes('/admin/') ? '' : ' target="_blank"'}>${esc(ev.title || 'Etkinlik')}</a>`
      : esc(ev.title || 'Etkinlik');
    const subParts = [];
    if (ev.actor) subParts.push(esc(ev.actor));
    if (ev.detail) subParts.push(esc(ev.detail));
    return `
      <div class="activity-row">
        <span class="activity-ico cat-${esc(cat)}">${msIcon(icoMap[cat] || 'history', 18)}</span>
        <div class="activity-body">
          <div class="activity-title">${titleHtml}</div>
          ${subParts.length ? `<div class="activity-sub">${subParts.join(' · ')}</div>` : ''}
        </div>
        <div class="activity-time">${esc(ev.time_formatted || ev.time || '')}</div>
      </div>
    `;
  }

  // ==================== 2B. RECENT ACTIVITY ====================
  async function renderActivitySection() {
    ws.innerHTML = '<div class="loading-state">Son etkinlik yükleniyor...</div>';
    try {
      const data = await apiGet('recent_activity', { filter: state.activityFilter, limit: 60 });
      const items = data.items || [];
      const filters = [
        { key: 'all', label: 'Tümü', icon: 'history' },
        { key: 'post', label: 'Yayınlar', icon: 'article' },
        { key: 'comment', label: 'Yorumlar', icon: 'comment' },
        { key: 'subscriber', label: 'Aboneler', icon: 'mail' },
        { key: 'visit', label: 'Ziyaretler', icon: 'bar_chart' },
        { key: 'author', label: 'Yazarlar', icon: 'group' },
        { key: 'system', label: 'Sistem', icon: 'settings' }
      ];
      ws.innerHTML = `
        <div class="section-toolbar">
          <div class="toolbar-left">
            <h2 style="margin:0;font-weight:400;">Son Etkinlik</h2>
          </div>
          <div class="toolbar-right">
            <button type="button" class="btn-outline btn-sm" id="refreshActivityBtn">${msIcon('sync', 16)} Yenile</button>
          </div>
        </div>
        <div class="activity-filter-bar">
          ${filters.map((f) => `<button type="button" class="activity-pill ${state.activityFilter === f.key ? 'active' : ''}" data-act-filter="${f.key}" title="${esc(f.label)}" aria-label="${esc(f.label)}">${msIcon(f.icon, 18)}</button>`).join('')}
        </div>
        ${items.length === 0
          ? `<div class="card card-pad" style="text-align:center;color:var(--muted);padding:42px 20px;">Bu filtrede henüz etkinlik kaydı bulunmuyor.</div>`
          : `<div class="activity-list">${items.map(renderActivityRow).join('')}</div>`}
      `;
      ws.querySelectorAll('[data-act-filter]').forEach((b) => {
        b.onclick = () => {
          state.activityFilter = b.dataset.actFilter;
          renderActivitySection();
        };
      });
      const refBtn = document.getElementById('refreshActivityBtn');
      if (refBtn) refBtn.onclick = renderActivitySection;
    } catch (err) {
      ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`;
    }
  }

  // ==================== 3. COMMENTS & BLOCKED COMMENTERS ====================
  function openBlockCommenterModal(cm) {
    const hasEmail = !!(cm.author_email && cm.author_email.trim());
    const hasIp = !!(cm.ip_address && cm.ip_address.trim());
    const hasName = !!(cm.author_name && cm.author_name.trim());
    const isAnonName = hasName && cm.author_name.trim().toLowerCase() === 'isimsiz';
    openModal({
      title: 'Yorumcuyu Engelle',
      bodyHtml: `
        <p style="margin:0 0 12px;font-size:13.5px;color:var(--muted);">
          Engellenen yorumcular bu blogda yeni yorum gönderemez. Engellenecek kriterleri seçin:
        </p>
        <div class="field">
          ${hasEmail ? `<label class="choice-row"><input type="checkbox" id="blkEmailChk" checked><span><strong>E-posta:</strong> ${esc(cm.author_email)}</span></label>` : ''}
          ${hasIp ? `<label class="choice-row"><input type="checkbox" id="blkIpChk" checked><span><strong>IP Adresi:</strong> <code>${esc(cm.ip_address)}</code></span></label>` : ''}
          ${hasName ? `<label class="choice-row"><input type="checkbox" id="blkNameChk" ${(!hasEmail && !hasIp && !isAnonName) ? 'checked' : ''}><span><strong>Yorumcu Adı:</strong> ${esc(cm.author_name)}</span></label>` : ''}
        </div>
        <div class="field">
          <label for="blkReasonInp">Engelleme Sebebi — İsteğe bağlı</label>
          <input type="text" id="blkReasonInp" maxlength="300" placeholder="Örn: Küfür, spam reklam, uygunsuz dil...">
        </div>
        <div class="field" style="margin-bottom:0;">
          <label for="blkExistingAct">Bu yorumcunun mevcut yorumlarına ne yapılsın?</label>
          <select id="blkExistingAct">
            <option value="spam" selected>Mevcut yorumlarını Spam'a taşı</option>
            <option value="delete">Mevcut yorumlarını kalıcı olarak sil</option>
            <option value="none">Mevcut yorumlara dokunma (yalnızca yenilerini engelle)</option>
          </select>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="blkCancel">İptal</button><button class="btn-danger" id="blkConfirm">${msIcon('block', 16)} Yorumcuyu Engelle</button>`
    });
    document.getElementById('blkCancel').onclick = closeModal;
    document.getElementById('blkConfirm').onclick = async () => {
      const eChk = document.getElementById('blkEmailChk');
      const iChk = document.getElementById('blkIpChk');
      const nChk = document.getElementById('blkNameChk');
      const blockEmail = !!(eChk && eChk.checked);
      const blockIp = !!(iChk && iChk.checked);
      const blockName = !!(nChk && nChk.checked);
      if (!blockEmail && !blockIp && !blockName) {
        toast('Lütfen en az bir engelleme kriteri seçin.');
        return;
      }
      try {
        const res = await apiPost('block_commenter', {
          comment_id: cm.id,
          block_email: blockEmail ? 1 : 0,
          block_ip: blockIp ? 1 : 0,
          block_name: blockName ? 1 : 0,
          reason: document.getElementById('blkReasonInp').value.trim(),
          existing_action: document.getElementById('blkExistingAct').value
        });
        closeModal();
        toast('Yorumcu engellendi.' + (res.affected_comments ? ` (${res.affected_comments} yorum işlendi)` : ''));
        renderCommentsSection();
      } catch (err) { toast(err.message); }
    };
  }

  function openManualBlockCommenterModal() {
    openModal({
      title: 'Manuel Yorumcu Engelle',
      bodyHtml: `
        <div class="field">
          <label for="mBlkType">Engelleme Türü</label>
          <select id="mBlkType">
            <option value="email">E-posta Adresi</option>
            <option value="ip">IP Adresi (joker * destekler, örn. 192.168.1.*)</option>
            <option value="name">Yorumcu Adı</option>
          </select>
        </div>
        <div class="field">
          <label for="mBlkVal">Engellenecek Değer</label>
          <input type="text" id="mBlkVal" placeholder="ornek@alanadi.com">
        </div>
        <div class="field" style="margin-bottom:0;">
          <label for="mBlkReason">Engelleme Sebebi — İsteğe bağlı</label>
          <input type="text" id="mBlkReason" maxlength="300" placeholder="Örn: Spam, uygunsuz yorum...">
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="mBlkCancel">İptal</button><button class="btn-danger" id="mBlkSave">${msIcon('block', 16)} Engelle</button>`
    });
    const typeSel = document.getElementById('mBlkType');
    const valInp = document.getElementById('mBlkVal');
    typeSel.onchange = () => {
      valInp.placeholder = typeSel.value === 'email' ? 'ornek@alanadi.com' : (typeSel.value === 'ip' ? '185.12.34.56 veya 185.12.34.*' : 'Engellenecek kullanıcı adı');
    };
    document.getElementById('mBlkCancel').onclick = closeModal;
    document.getElementById('mBlkSave').onclick = async () => {
      const mv = valInp.value.trim();
      if (!mv) { toast('Lütfen engellenecek değeri girin.'); return; }
      try {
        await apiPost('block_commenter', {
          match_type: typeSel.value,
          match_value: mv,
          reason: document.getElementById('mBlkReason').value.trim()
        });
        closeModal();
        toast('Engelleme kuralı eklendi.');
        renderCommentsSection();
      } catch (err) { toast(err.message); }
    };
  }

  async function renderCommentsSection() {
    ws.innerHTML = '<div class="loading-state">Yorumlar yükleniyor...</div>';
    try {
      const canManageBlocks = canDo('settings_comments');
      const isBlockedView = (state.commentFilter === 'blocked' && canManageBlocks);
      const data = isBlockedView
        ? await apiGet('list_blocked_commenters')
        : await apiGet('list_comments', { status: state.commentFilter });
      const c = data.counts || { published: 0, pending: 0, spam: 0, trash: 0, blocked: 0 };
      const totalComments = (c.published || 0) + (c.pending || 0) + (c.spam || 0);
      const filterNames = {
        published: `Yayınlananlar · ${c.published || 0}`,
        pending: `Denetim · ${c.pending || 0}`,
        spam: `Spam · ${c.spam || 0}`,
        all: `Tümü · ${totalComments}`,
        trash: `Çöp Kutusu · ${c.trash || 0}`,
        blocked: `Yayınlananlar · ${c.published || 0}`
      };
      const activeFilterText = filterNames[state.commentFilter] || filterNames.published;

      const toolbarHtml = `
        <div class="section-toolbar comments-toolbar">
          <div class="toolbar-left">
            <button type="button" class="btn-outline ${!isBlockedView ? 'is-active-pill' : ''}" id="commentFilterBtn" title="Yorum durumu filtresi">
              ${msIcon('filter_list', 16)}
              <span class="cbtn-label">${esc(activeFilterText)}${msIcon('arrow_drop_down', 16)}</span>
            </button>
          </div>
          ${canManageBlocks ? `
          <div class="toolbar-right">
            <button type="button" class="btn-outline ${isBlockedView ? 'is-active-pill' : ''}" id="viewBlockedBtn" title="Engellenen yorumcular">
              ${msIcon('block', 16)}<span>Engellenenler · ${c.blocked || 0}</span>
            </button>
            <button type="button" class="btn-orange" id="addBlockedRuleBtn" title="Manuel yorumcu engelle">
              ${msIcon('add', 17)}<span>Yorumcu Engelle</span>
            </button>
          </div>` : ''}
        </div>
        <div class="filter-menu-pop" id="commentFilterMenu">
          <div class="filter-menu-head">Durum</div>
          <button type="button" class="filter-menu-item ${state.commentFilter === 'published' ? 'active' : ''}" data-cfilter="published">
            <span class="filter-menu-item-l">${msIcon('publish', 16)} Yayınlananlar</span><small>${c.published || 0}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.commentFilter === 'pending' ? 'active' : ''}" data-cfilter="pending">
            <span class="filter-menu-item-l">${msIcon('schedule', 16)} Denetim</span><small>${c.pending || 0}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.commentFilter === 'spam' ? 'active' : ''}" data-cfilter="spam">
            <span class="filter-menu-item-l">${msIcon('report', 16)} Spam</span><small>${c.spam || 0}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.commentFilter === 'all' ? 'active' : ''}" data-cfilter="all">
            <span class="filter-menu-item-l">${msIcon('comment', 16)} Tümü</span><small>${totalComments}</small>
          </button>
          <button type="button" class="filter-menu-item ${state.commentFilter === 'trash' ? 'active' : ''}" data-cfilter="trash">
            <span class="filter-menu-item-l">${msIcon('delete', 16)} Çöp Kutusu</span><small>${c.trash || 0}</small>
          </button>
          ${canManageBlocks ? `
          <button type="button" class="filter-menu-item ${state.commentFilter === 'blocked' ? 'active' : ''}" data-cfilter="blocked">
            <span class="filter-menu-item-l">${msIcon('block', 16)} Engellenenler</span><small>${c.blocked || 0}</small>
          </button>` : ''}
        </div>
      `;

      if (isBlockedView) {
        const rules = data.blocked || [];
        ws.innerHTML = `
          ${toolbarHtml}
          <div>
            ${rules.length === 0
              ? `<div class="card card-pad" style="text-align:center;color:var(--muted);padding:36px;">Engellenen yorumcu yok.</div>`
              : rules.map((r) => `
                <div class="comment-row blocked-rule-row">
                  <div class="comment-av blocked-av">${msIcon('block', 18)}</div>
                  <div class="comment-content-col">
                    <div class="comment-head" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                      <span class="blocked-type-pill type-${esc(r.match_type)}">${esc(r.type_label || r.match_type)}</span>
                      <strong>${esc(r.match_value)}</strong>
                      <span>• ${esc(r.date_formatted)}</span>
                    </div>
                    ${r.reason ? `<div class="comment-text" style="color:var(--muted);font-size:13px;">${esc(r.reason)}</div>` : ''}
                  </div>
                  <div class="comment-ops">
                    <button class="btn-outline btn-sm" data-unblock-id="${r.id}">${msIcon('check', 15)} Kaldır</button>
                  </div>
                </div>
              `).join('')}
          </div>
        `;
      } else {
        ws.innerHTML = `
          ${toolbarHtml}
          <div>
            ${data.comments.length === 0 ? `<div class="card card-pad" style="text-align:center;color:var(--muted);padding:36px;">${state.commentFilter === 'trash' ? 'Çöp kutusunda yorum bulunmuyor.' : 'Bu kategoride yorum bulunmuyor.'}</div>`
            : data.comments.map((cm) => {
              const isStaff = parseInt(cm.user_id || 0, 10) > 0;
              const isTrash = cm.status === 'trash';
              const subBits = [];
              if (cm.author_email) subBits.push(esc(cm.author_email));
              if (cm.ip_address) subBits.push('IP: ' + esc(cm.ip_address));
              return `
              <div class="comment-row">
                <div class="comment-av">${esc((cm.author_name || 'M').charAt(0).toUpperCase())}</div>
                <div class="comment-content-col">
                  <div class="comment-head">
                    <strong>${esc(cm.author_name)}</strong>
                    ${isTrash ? `<span class="status-trash">Çöp Kutusu</span>` : ''}
                    ${cm.is_blocked ? `<span class="badge-blocked">Engelli</span>` : ''}
                    <span>• ${isTrash ? 'Silinme: ' : ''}${esc(cm.date_formatted)} •</span>
                    <a href="${esc(cm.post_url)}" target="_blank">${esc(cm.post_title || 'Yayın')}</a>
                  </div>
                  ${subBits.length ? `<div class="comment-submeta">${subBits.join(' · ')}</div>` : ''}
                  <div class="comment-text">${esc(cm.content)}</div>
                </div>
                <div class="comment-ops">
                  ${isTrash ? `
                    <button class="icon-btn sm" data-cop="restore" data-cid="${cm.id}" title="Geri yükle">${msIcon('restore_from_trash', 18)}</button>
                    <button class="icon-btn sm danger" data-cop="purge" data-cid="${cm.id}" title="Kalıcı olarak sil">${msIcon('delete', 18)}</button>
                  ` : `
                    ${cm.status !== 'published' ? `<button class="icon-btn sm" data-cop="published" data-cid="${cm.id}" title="Onayla">${msIcon('check', 18)}</button>` : ''}
                    <button class="icon-btn sm" data-cop="reply" data-cid="${cm.id}" title="Yanıtla">${msIcon('reply', 18)}</button>
                    ${cm.status !== 'spam' ? `<button class="icon-btn sm" data-cop="spam" data-cid="${cm.id}" title="Spam">${msIcon('report', 18)}</button>` : ''}
                    ${(canManageBlocks && !isStaff) ? `<button class="icon-btn sm danger" data-cop="block" data-cid="${cm.id}" title="Yorumcuyu engelle">${msIcon('block', 18)}</button>` : ''}
                    <button class="icon-btn sm" data-cop="delete" data-cid="${cm.id}" title="Çöp kutusuna taşı">${msIcon('delete', 18)}</button>
                  `}
                </div>
              </div>
            `;
            }).join('')}
          </div>
        `;
      }

      const cFilterBtn = document.getElementById('commentFilterBtn');
      const cFilterMenu = document.getElementById('commentFilterMenu');
      if (cFilterBtn && cFilterMenu) {
        const closeCMenu = () => cFilterMenu.classList.remove('open');
        cFilterBtn.onclick = (e) => {
          e.stopPropagation();
          const willOpen = !cFilterMenu.classList.contains('open');
          closeCMenu();
          if (willOpen) {
            const r = cFilterBtn.getBoundingClientRect();
            cFilterMenu.style.top = (r.bottom + 6) + 'px';
            cFilterMenu.style.left = Math.min(window.innerWidth - 240, Math.max(12, r.left)) + 'px';
            cFilterMenu.classList.add('open');
            setTimeout(() => document.addEventListener('click', closeCMenu, { once: true }), 0);
          }
        };
        cFilterMenu.querySelectorAll('[data-cfilter]').forEach((b) => {
          b.onclick = () => {
            state.commentFilter = b.dataset.cfilter;
            closeCMenu();
            renderCommentsSection();
          };
        });
      }
      const vbBtn = document.getElementById('viewBlockedBtn');
      if (vbBtn) {
        vbBtn.onclick = () => {
          state.commentFilter = isBlockedView ? 'published' : 'blocked';
          renderCommentsSection();
        };
      }
      const abBtn = document.getElementById('addBlockedRuleBtn');
      if (abBtn) abBtn.onclick = openManualBlockCommenterModal;

      if (isBlockedView) {
        ws.querySelectorAll('[data-unblock-id]').forEach((btn) => {
          btn.onclick = async () => {
            if (!confirm('Bu yorumcunun engeli kaldırılsın mı?')) return;
            try {
              await apiPost('unblock_commenter', { id: parseInt(btn.dataset.unblockId, 10) });
              toast('Engel kaldırıldı.');
              renderCommentsSection();
            } catch (err) { toast(err.message); }
          };
        });
      } else {
        ws.querySelectorAll('[data-cop]').forEach((btn) => {
          btn.onclick = async () => {
            const cid = parseInt(btn.dataset.cid, 10);
            const op = btn.dataset.cop;
            if (op === 'block') {
              const targetCm = (data.comments || []).find((x) => parseInt(x.id, 10) === cid);
              if (targetCm) openBlockCommenterModal(targetCm);
              return;
            }
            if (op === 'restore') {
              try {
                await apiPost('trash_restore', { kind: 'comment', id: cid });
                updateTrashBadge(Math.max(0, (state.trashCount || 0) - 1));
                toast('Yorum geri yüklendi.');
                renderCommentsSection();
              } catch (err) { toast(err.message); }
              return;
            }
            if (op === 'purge') {
              if (!confirm('Bu yorum kalıcı olarak silinsin mi? Bu işlem geri alınamaz.')) return;
              try {
                await apiPost('trash_delete_permanent', { kind: 'comment', id: cid });
                updateTrashBadge(Math.max(0, (state.trashCount || 0) - 1));
                toast('Yorum kalıcı olarak silindi.');
                renderCommentsSection();
              } catch (err) { toast(err.message); }
              return;
            }
            if (op === 'reply') {
              const text = prompt('Yoruma yanıtınızı yazın:');
              if (!text || !text.trim()) return;
              await apiPost('comment_action', { id: cid, op: 'reply', content: text.trim() });
              toast('Yanıt yayınlandı.');
            } else {
              if (op === 'delete' && !confirm('Yorum çöp kutusuna taşınsın mı?')) return;
              await apiPost('comment_action', { id: cid, op });
              if (op === 'delete') {
                updateTrashBadge((state.trashCount || 0) + 1);
                toast('Yorum çöp kutusuna taşındı.');
              } else {
                toast('Yorum güncellendi.');
              }
            }
            renderCommentsSection();
          };
        });
      }
    } catch (err) { ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`; }
  }

  // ==================== 4. EARNINGS (MINIMALIST ICON PAYMENTS, ORDERS & ADS) ====================
  async function renderEarningsSection() {
    const activeTab = state.earningsTab || 'gateways';
    const s = state.blog.settings_arr || {};
    ws.innerHTML = '<div class="loading-state">Yükleniyor...</div>';
    try {
      const payData = await apiGet('get_payment_settings');
      const catalog = payData.catalog || [];
      const savedGws = payData.gateways || {};
      const callbacks = payData.callbacks || {};
      const summary = payData.summary || { counts: { all: 0, paid: 0, pending: 0, failed: 0 }, totals_display: '0,00 ₺' };
      const orders = payData.orders || [];
      const readyCount = Object.values(savedGws).filter((x) => parseInt(x.ready || 0, 10) === 1).length;

      const gwIcoMap = {
        iyzico: 'credit_card',
        paytr: 'shield',
        shopier: 'shopping_bag',
        papara: 'wallet',
        bank_transfer: 'account_balance',
        stripe: 'public',
        paypal: 'payments',
        coinbase: 'crypto'
      };
      const gwShortName = {
        bank_transfer: 'IBAN / FAST',
        coinbase: 'Coinbase'
      };

      const renderGwCard = (gw) => {
        const cfg = savedGws[gw.id] || {};
        const enabled = parseInt(cfg.enabled || 0, 10) === 1;
        const ready = parseInt(cfg.ready || 0, 10) === 1;
        const cb = callbacks[gw.id] || '';
        const icoName = gwIcoMap[gw.id] || 'payments';
        const dispName = gwShortName[gw.id] || gw.name;
        const statusPill = ready
          ? `<span class="pay-status-pill st-paid">Aktif</span>`
          : (enabled ? `<span class="pay-status-pill st-pending">Eksik</span>` : '');
        return `
          <div class="card pay-gw-admin-card ${enabled ? 'is-open' : ''}" data-gw-card="${esc(gw.id)}">
            <div class="pay-gw-card-head">
              <div class="pay-gw-head-left">
                <span class="pay-gw-ico-box" style="--gw-col:${esc(gw.color)};">${msIcon(icoName, 18)}</span>
                <div class="pay-gw-title-wrap">
                  <strong>${esc(dispName)}</strong>
                  ${statusPill}
                </div>
              </div>
              <label class="switch" title="${enabled ? 'Kapat' : 'Aç'}">
                <input type="checkbox" class="gw-enable-chk" data-gw-id="${esc(gw.id)}" ${enabled ? 'checked' : ''}>
                <span class="slider"></span>
              </label>
            </div>
            <div class="pay-gw-card-body" style="display:${enabled ? 'block' : 'none'};">
              <div class="pay-gw-fields">
                ${(gw.fields || []).map((f) => {
                  const fid = `gw_${gw.id}_${f.key}`;
                  if (f.type === 'checkbox') {
                    return `<label class="choice-row" style="grid-column:1 / -1;"><input type="checkbox" id="${esc(fid)}" data-gw-field="${esc(gw.id)}.${esc(f.key)}" ${parseInt(cfg[f.key] || 0, 10) ? 'checked' : ''}><span>${esc(f.label)}</span></label>`;
                  }
                  const hasVal = !!(cfg[f.key] && String(cfg[f.key]).trim());
                  return `
                    <div class="field" style="margin-bottom:0;">
                      <label for="${esc(fid)}">${esc(f.label)}${f.type === 'password' && hasVal ? ' ✓' : ''}</label>
                      <input type="${f.type === 'password' ? 'password' : 'text'}" id="${esc(fid)}" data-gw-field="${esc(gw.id)}.${esc(f.key)}" value="${f.type === 'password' ? '' : esc(cfg[f.key] || '')}" placeholder="${f.type === 'password' && hasVal ? '••••••••' : esc(f.placeholder || '')}" autocomplete="off">
                    </div>`;
                }).join('')}
              </div>
              ${gw.id !== 'bank_transfer' ? `
              <div class="pay-cb-row">
                ${msIcon('link', 14)}
                <code>${esc(cb)}</code>
                <button type="button" class="icon-btn sm" data-copy-cb="${esc(cb)}" title="Callback URL kopyala">${msIcon('content_copy', 15)}</button>
              </div>` : ''}
            </div>
          </div>
        `;
      };

      const trGateways = catalog.filter((g) => g.region === 'tr' || g.region === 'both');
      const globalGateways = catalog.filter((g) => g.region === 'global');

      const statusMap = {
        paid: ['Ödendi', 'st-paid'],
        pending: ['Bekliyor', 'st-pending'],
        failed: ['Hata', 'st-failed'],
        cancelled: ['İptal', 'st-off'],
        refunded: ['İade', 'st-off']
      };

      ws.innerHTML = `
        <div class="section-toolbar earnings-toolbar">
          <div class="toolbar-left">
            <button type="button" class="btn-outline ${activeTab === 'gateways' ? 'is-active-pill' : ''}" data-etab="gateways">${msIcon('payments', 16)}<span>Ödeme · ${readyCount}</span></button>
            <button type="button" class="btn-outline ${activeTab === 'orders' ? 'is-active-pill' : ''}" data-etab="orders">${msIcon('inbox', 16)}<span>İşlemler · ${summary.counts.all || 0}</span></button>
            <button type="button" class="btn-outline ${activeTab === 'adsense' ? 'is-active-pill' : ''}" data-etab="adsense">${msIcon('bar_chart', 16)}<span>Reklamlar</span></button>
          </div>
          ${(activeTab === 'gateways' || activeTab === 'adsense') ? `
          <div class="toolbar-right">
            ${activeTab === 'gateways' ? `<button type="button" class="btn-orange" id="savePaymentGatewaysBtn">${msIcon('check', 16)}<span>Kaydet</span></button>` : ''}
            ${activeTab === 'adsense' ? `<button type="button" class="btn-orange" id="saveEarningsBtn">${msIcon('check', 16)}<span>Kaydet</span></button>` : ''}
          </div>` : ''}
        </div>

        <div id="earnPaneGateways" style="display:${activeTab === 'gateways' ? 'block' : 'none'};">
          <div class="pay-group-head">${msIcon('credit_card', 15)}<span>Türkiye</span></div>
          <div class="pay-gw-grid">${trGateways.map(renderGwCard).join('')}</div>
          <div class="pay-group-head" style="margin-top:16px;">${msIcon('public', 15)}<span>Global</span></div>
          <div class="pay-gw-grid">${globalGateways.map(renderGwCard).join('')}</div>
        </div>

        <div id="earnPaneOrders" style="display:${activeTab === 'orders' ? 'block' : 'none'};">
          <div class="pay-kpi-row">
            <div class="card pay-kpi-card"><span class="pay-kpi-ico k-org">${msIcon('payments', 18)}</span><div><small>Toplam</small><strong>${esc(summary.totals_display)}</strong></div></div>
            <div class="card pay-kpi-card"><span class="pay-kpi-ico k-grn">${msIcon('check', 18)}</span><div><small>Ödendi</small><strong>${summary.counts.paid || 0}</strong></div></div>
            <div class="card pay-kpi-card"><span class="pay-kpi-ico k-ylw">${msIcon('schedule', 18)}</span><div><small>Bekleyen</small><strong>${summary.counts.pending || 0}</strong></div></div>
            <div class="card pay-kpi-card"><span class="pay-kpi-ico k-red">${msIcon('report', 18)}</span><div><small>Hata</small><strong>${summary.counts.failed || 0}</strong></div></div>
          </div>
          <div>
            ${orders.length === 0
              ? `<div class="card card-pad" style="text-align:center;color:var(--muted);padding:34px;">Henüz işlem yok.</div>`
              : orders.map((o) => {
                const stMeta = statusMap[o.status] || [o.status, 'st-off'];
                const gwIco = gwIcoMap[o.gateway] || 'payments';
                return `
                  <div class="comment-row pay-order-row">
                    <div class="comment-av" style="background:#f8f9fa;color:#3c4043;">${msIcon(gwIco, 18)}</div>
                    <div class="comment-content-col">
                      <div class="comment-head" style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;">
                        <strong>${esc(o.amount_formatted)}</strong>
                        <span class="pay-status-pill ${stMeta[1]}">${esc(stMeta[0])}</span>
                        <code>${esc(o.order_code)}</code>
                        <span>• ${esc(o.date_formatted)}</span>
                      </div>
                      <div class="comment-submeta">${esc(o.item_name)} · ${esc(o.payer_name || 'Ziyaretçi')}${o.payer_email ? ` · ${esc(o.payer_email)}` : ''}</div>
                    </div>
                    <div class="comment-ops">
                      ${o.status !== 'paid' ? `<button class="icon-btn sm" data-pay-op="paid" data-pay-id="${o.id}" title="Onayla">${msIcon('check', 18)}</button>` : ''}
                      ${o.status === 'pending' ? `<button class="icon-btn sm" data-pay-op="cancelled" data-pay-id="${o.id}" title="İptal">${msIcon('close', 18)}</button>` : ''}
                      <button class="icon-btn sm danger" data-pay-op="delete" data-pay-id="${o.id}" title="Sil">${msIcon('delete', 18)}</button>
                    </div>
                  </div>
                `;
              }).join('')}
          </div>
        </div>

        <div id="earnPaneAdsense" style="display:${activeTab === 'adsense' ? 'block' : 'none'};">
          <div class="card card-pad">
            <div class="field">
              <label class="field-ico-label">${msIcon('badge', 15)} AdSense Kimliği</label>
              <input type="text" id="earnPubId" value="${esc(s.adsense_pub_id || '')}" placeholder="ca-pub-...">
            </div>
            <div class="field">
              <label class="field-ico-label">${msIcon('article', 15)} ads.txt</label>
              <textarea id="earnAdsTxt" rows="2" placeholder="google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0">${esc(s.custom_ads_txt || '')}</textarea>
            </div>
            <div class="field">
              <label class="field-ico-label">${msIcon('code', 15)} Üstbilgi Reklamı</label>
              <textarea id="earnAdHeader" class="code-textarea" style="min-height:70px;">${esc(s.ad_header || '')}</textarea>
            </div>
            <div class="field">
              <label class="field-ico-label">${msIcon('code', 15)} Kenar Çubuğu Reklamı</label>
              <textarea id="earnAdSidebar" class="code-textarea" style="min-height:70px;">${esc(s.ad_sidebar || '')}</textarea>
            </div>
            <div class="field" style="margin-bottom:0;">
              <label class="field-ico-label">${msIcon('code', 15)} Yayın Altı Reklamı</label>
              <textarea id="earnAdPost" class="code-textarea" style="min-height:70px;">${esc(s.ad_below_post || '')}</textarea>
            </div>
          </div>
        </div>
      `;

      ws.querySelectorAll('[data-etab]').forEach((btn) => {
        btn.onclick = () => {
          state.earningsTab = btn.dataset.etab;
          renderEarningsSection();
        };
      });

      ws.querySelectorAll('.gw-enable-chk').forEach((chk) => {
        chk.onchange = () => {
          const card = ws.querySelector(`[data-gw-card="${chk.dataset.gwId}"]`);
          if (!card) return;
          card.classList.toggle('is-open', chk.checked);
          const b = card.querySelector('.pay-gw-card-body');
          if (b) b.style.display = chk.checked ? 'block' : 'none';
        };
      });

      ws.querySelectorAll('[data-copy-cb]').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await navigator.clipboard.writeText(btn.dataset.copyCb || '');
            toast('Callback URL kopyalandı.');
          } catch (_) {
            prompt('Callback URL:', btn.dataset.copyCb || '');
          }
        };
      });

      const savePayBtn = document.getElementById('savePaymentGatewaysBtn');
      if (savePayBtn) {
        savePayBtn.onclick = async () => {
          const payload = {};
          catalog.forEach((gw) => {
            const enChk = ws.querySelector(`.gw-enable-chk[data-gw-id="${gw.id}"]`);
            const row = { enabled: enChk && enChk.checked ? 1 : 0 };
            (gw.fields || []).forEach((f) => {
              const el = document.getElementById(`gw_${gw.id}_${f.key}`);
              if (!el) return;
              row[f.key] = f.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value.trim();
            });
            payload[gw.id] = row;
          });
          try {
            const res = await apiPost('save_payment_gateways', { gateways: payload });
            if (res.blog) state.blog = res.blog;
            toast('Ödeme yöntemleri kaydedildi.');
            renderEarningsSection();
          } catch (err) { toast(err.message); }
        };
      }

      ws.querySelectorAll('[data-pay-op]').forEach((btn) => {
        btn.onclick = async () => {
          const op = btn.dataset.payOp;
          const id = parseInt(btn.dataset.payId, 10);
          if (op === 'delete' && !confirm('Kayıt silinsin mi?')) return;
          try {
            await apiPost('payment_order_action', { id, op });
            toast('İşlem güncellendi.');
            renderEarningsSection();
          } catch (err) { toast(err.message); }
        };
      });

      const saveAdsBtn = document.getElementById('saveEarningsBtn');
      if (saveAdsBtn) {
        saveAdsBtn.onclick = async () => {
          try {
            const res = await apiPost('save_settings', {
              settings: {
                adsense_pub_id: document.getElementById('earnPubId').value.trim(),
                custom_ads_txt: document.getElementById('earnAdsTxt').value,
                custom_ads_enabled: document.getElementById('earnAdsTxt').value.trim() ? 1 : 0,
                ad_header: document.getElementById('earnAdHeader').value,
                ad_sidebar: document.getElementById('earnAdSidebar').value,
                ad_below_post: document.getElementById('earnAdPost').value
              }
            });
            state.blog = res.blog;
            toast('Reklam ayarları kaydedildi.');
          } catch (err) { toast(err.message); }
        };
      }
    } catch (err) {
      ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`;
    }
  }

  // ==================== 5. LAYOUT (OFFICIAL GOOGLE BLOGGER WIDGETS & ICON ACTIONS) ====================
  const GADGET_CATALOG = [
    { type: 'Header', icon: 'edit', name: 'Üstbilgi', desc: 'Blog başlığı, açıklama ve logo' },
    { type: 'Blog', icon: 'article', name: 'Blog Kayıtları', desc: 'Ana yazı ve sayfa akışı' },
    { type: 'Label', icon: 'label', name: 'Kategoriler', desc: 'Yayın kategorileri listesi veya bulutu' },
    { type: 'FollowByEmail', icon: 'mail', name: 'E-posta ile Takip Et', desc: 'E-posta abonelik formu' },
    { type: 'FeaturedPost', icon: 'star', name: 'Öne Çıkan Yayın', desc: 'Seçili yayını vurgula' },
    { type: 'PopularPosts', icon: 'bar_chart', name: 'Popüler Yayınlar', desc: 'En çok okunan yazılar' },
    { type: 'BlogSearch', icon: 'search', name: 'Blog Arama', desc: 'Blog içi arama kutusu' },
    { type: 'BlogArchive', icon: 'history', name: 'Blog Arşivi', desc: 'Yıl ve ay arşivi' },
    { type: 'PageList', icon: 'article', name: 'Sayfalar', desc: 'Sabit sayfa menüsü' },
    { type: 'ContactForm', icon: 'inbox', name: 'İletişim Formu', desc: 'Ziyaretçi mesaj formu' },
    { type: 'HTML', icon: 'code', name: 'HTML/JavaScript', desc: 'Özel HTML veya JS kodu' },
    { type: 'Text', icon: 'edit', name: 'Metin', desc: 'Düz bilgilendirme metni' },
    { type: 'Image', icon: 'image', name: 'Resim', desc: 'Başlıklı ve linkli görsel' },
    { type: 'LinkList', icon: 'link', name: 'Bağlantı Listesi', desc: 'Özel link listesi' },
    { type: 'Stats', icon: 'bar_chart', name: 'Blog İstatistikleri', desc: 'Toplam görüntüleme sayacı' },
    { type: 'Feed', icon: 'rss_feed', name: 'Feed · RSS / Atom', desc: 'RSS ve Atom bağlantıları' },
    { type: 'RecentPosts', icon: 'article', name: 'Son Yayınlar', desc: 'En yeni yazılar listesi' },
    { type: 'RandomPosts', icon: 'sync', name: 'Rastgele Yayınlar', desc: 'Rastgele yazı önerileri' },
    { type: 'RecentComments', icon: 'comment', name: 'Son Yorumlar', desc: 'Güncel okuyucu yorumları' },
    { type: 'SocialLinks', icon: 'open_in_new', name: 'Sosyal Medya', desc: 'Sosyal profil ikonları' },
    { type: 'TableOfContents', icon: 'menu_book', name: 'İçindekiler', desc: 'Otomatik başlık listesi' },
    { type: 'Quote', icon: 'comment', name: 'Alıntı', desc: 'Günün sözü kartı' },
    { type: 'Countdown', icon: 'schedule', name: 'Geri Sayım', desc: 'Canlı tarih sayacı' },
    { type: 'CategoryPosts', icon: 'label', name: 'Kategori Yayınları', desc: 'Seçili kategoriden son yazılar' },
    { type: 'VideoEmbed', icon: 'visibility', name: 'Video / YouTube', desc: 'Duyarlı YouTube veya Vimeo oynatıcı' },
    { type: 'ReadingStats', icon: 'bar_chart', name: 'Blog Özeti', desc: 'Yayın, kategori, yorum ve abone kartları' },
    { type: 'AuthorList', icon: 'group', name: 'Yazarlar', desc: 'Blog ekibi, avatar ve yazı sayıları' },
    { type: 'AudioEmbed', icon: 'rss_feed', name: 'Podcast / Ses', desc: 'MP3, Spotify veya SoundCloud oynatıcı' },
    { type: 'Playlist', icon: 'playlist_play', name: 'Oynatma Listesi (Playlist)', desc: 'YouTube, Spotify, MP3 ve videoları döngüde oynatır' },
    { type: 'Payment', icon: 'payments', name: 'Ödeme', desc: 'Türkiye ve global ödeme / bağış al' },
    { type: 'QuickLinks', icon: 'link', name: 'Hızlı Kartlar', desc: 'Açıklamalı bağlantı kartları' },
    { type: 'ProgressBar', icon: 'bar_chart', name: 'Hedef Çubuğu', desc: 'Manuel veya otomatik ilerleme çubuğu' },
    { type: 'RelatedPosts', icon: 'article', name: 'Benzer Yayınlar', desc: 'Aynı kategoriden önerilen yazılar' }
  ];

  function canonicalWidgetTypeJs(raw) {
    const k = String(raw || 'HTML').toLowerCase().replace(/[_-]/g, '');
    const map = {
      header: 'Header', blog: 'Blog', pages: 'PageList', pagelist: 'PageList',
      search: 'BlogSearch', blogsearch: 'BlogSearch',
      followemail: 'FollowByEmail', followbyemail: 'FollowByEmail',
      featuredpost: 'FeaturedPost', popular: 'PopularPosts', popularposts: 'PopularPosts',
      labels: 'Label', label: 'Label', category: 'Label', categories: 'Label', kategori: 'Label', kategoriler: 'Label',
      archive: 'BlogArchive', blogarchive: 'BlogArchive',
      stats: 'Stats', links: 'LinkList', linklist: 'LinkList',
      follow: 'Feed', feed: 'Feed', contactform: 'ContactForm',
      html: 'HTML', text: 'Text', image: 'Image',
      recentposts: 'RecentPosts', recentcomments: 'RecentComments', randomposts: 'RandomPosts',
      social: 'SocialLinks', sociallinks: 'SocialLinks',
      toc: 'TableOfContents', tableofcontents: 'TableOfContents',
      quote: 'Quote', countdown: 'Countdown',
      categoryposts: 'CategoryPosts', videoembed: 'VideoEmbed', video: 'VideoEmbed',
      readingstats: 'ReadingStats', blogsummary: 'ReadingStats',
      authorlist: 'AuthorList', authors: 'AuthorList',
      audioembed: 'AudioEmbed', audio: 'AudioEmbed', podcast: 'AudioEmbed',
      playlist: 'Playlist', mediaplaylist: 'Playlist', musicplaylist: 'Playlist', calmalistesi: 'Playlist',
      payment: 'Payment', odeme: 'Payment', donate: 'Payment', bagis: 'Payment',
      quicklinks: 'QuickLinks', shortcuts: 'QuickLinks',
      progressbar: 'ProgressBar', goal: 'ProgressBar', progress: 'ProgressBar',
      relatedposts: 'RelatedPosts', related: 'RelatedPosts',
      attribution: 'Attribution', adsense: 'AdSense', textlist: 'TextList'
    };
    return map[k] || raw || 'HTML';
  }

  function getDefaultWidgetCss(gType, domId) {
    const sel = domId ? '#' + domId : '#widget';
    const base = `/* ${gType} — Aktif Varsayılan CSS · ${sel} veya #widget */\n${sel} {\n  background: var(--surface);\n  color: var(--text);\n  border: 1px solid var(--border);\n  border-radius: 10px;\n  padding: 16px 18px;\n  box-shadow: 0 1px 2px rgba(0, 0, 0, .05);\n}\n${sel} .widget-title {\n  margin: 0 0 12px;\n  font-size: 13.5px;\n  font-weight: 700;\n  text-transform: uppercase;\n  color: var(--muted);\n  padding-bottom: 7px;\n  border-bottom: 1px solid var(--border);\n}`;
    const extras = {
      Label: `\n${sel} .label-cloud { display: flex; flex-wrap: wrap; gap: 7px; }\n${sel} .label-cloud a { padding: 4px 10px; border-radius: 14px; background: var(--subtle); color: var(--text); font-size: 12.5px; }`,
      PopularPosts: `\n${sel} .popular-list { display: flex; flex-direction: column; gap: 11px; }\n${sel} .pop-rank { background: var(--subtle); color: var(--primary); border-radius: 50%; }\n${sel} .pop-title { font-weight: 600; font-size: 13.5px; color: var(--text); }`,
      RecentPosts: `\n${sel} .popular-list { display: flex; flex-direction: column; gap: 11px; }\n${sel} .pop-title { font-weight: 600; font-size: 13.5px; color: var(--text); }`,
      RandomPosts: `\n${sel} .popular-list { display: flex; flex-direction: column; gap: 11px; }\n${sel} .pop-title { font-weight: 600; font-size: 13.5px; color: var(--text); }`,
      FeaturedPost: `\n${sel} .feat-img img { width: 100%; max-height: 160px; object-fit: cover; border-radius: 8px; }\n${sel} .feat-title { font-weight: 700; font-size: 15px; color: var(--text); }`,
      FollowByEmail: `\n${sel} .follow-desc { font-size: 13px; color: var(--muted); margin-bottom: 10px; }\n${sel} .follow-email-form input[type="email"] { padding: 9px 11px; border: 1px solid var(--border); border-radius: 6px; }\n${sel} .follow-email-form .btn-primary { width: 100%; }`,
      ContactForm: `\n${sel} .contact-form { display: flex; flex-direction: column; gap: 8px; }\n${sel} .contact-form input, ${sel} .contact-form textarea { padding: 8px 10px; border: 1px solid var(--border); border-radius: 6px; }`,
      BlogSearch: `\n${sel} .search-form { display: flex; border: 1px solid var(--border); border-radius: 6px; overflow: hidden; }\n${sel} .search-form button { background: var(--primary); color: #fff; }`,
      BlogArchive: `\n${sel} .archive-tree summary { padding: 4px 0; font-size: 13.5px; }\n${sel} .arch-posts { font-size: 12.5px; }`,
      SocialLinks: `\n${sel} .social-grid { display: flex; flex-wrap: wrap; gap: 8px; }\n${sel} .social-icon-btn { width: 38px; height: 38px; border-radius: 50%; }`,
      Stats: `\n${sel} .stats-card { text-align: center; padding: 12px; background: var(--subtle); border-radius: 8px; }\n${sel} .stats-num { font-size: 26px; font-weight: 700; color: var(--primary); }`,
      TableOfContents: `\n${sel} .toc-list { display: flex; flex-direction: column; gap: 5px; font-size: 13px; }`,
      Quote: `\n${sel} .quote-box { padding-left: 14px; border-left: 3px solid var(--primary); }\n${sel} .quote-text { font-style: italic; font-size: 14px; }`,
      Countdown: `\n${sel} .countdown-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }\n${sel} .countdown-num { font-size: 18px; font-weight: 700; color: var(--primary); }`,
      CategoryPosts: `\n${sel} .popular-list { display: flex; flex-direction: column; gap: 11px; }\n${sel} .pop-title { font-weight: 600; font-size: 13.5px; color: var(--text); }`,
      VideoEmbed: `\n${sel} .video-widget-frame { border-radius: 8px; overflow: hidden; }`,
      ReadingStats: `\n${sel} .rstats-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }\n${sel} .rstats-tile { background: var(--subtle); border-radius: 8px; padding: 10px; }`,
      AuthorList: `\n${sel} .author-list-widget { display: flex; flex-direction: column; gap: 12px; }\n${sel} .author-list-av { width: 38px; height: 38px; border-radius: 50%; }`,
      AudioEmbed: `\n${sel} .audio-card { padding: 12px; border-radius: 8px; background: var(--subtle); }`,
      Playlist: `\n${sel} .playlist-widget .pl-stage { border-radius: 8px; overflow: hidden; }\n${sel} .playlist-widget .pl-item.is-active .pl-item-btn { border-color: var(--primary); }`,
      Payment: `\n${sel} .payment-widget .pay-price-tag { color: var(--primary); }\n${sel} .payment-widget .pay-submit-btn { border-radius: 8px; }`,
      QuickLinks: `\n${sel} .qlink-card { padding: 10px 12px; border-radius: 8px; border: 1px solid var(--border); }`,
      ProgressBar: `\n${sel} .pbar-track { height: 9px; border-radius: 99px; background: var(--subtle); }\n${sel} .pbar-fill { background: var(--primary); }`,
      RelatedPosts: `\n${sel} .popular-list { display: flex; flex-direction: column; gap: 11px; }\n${sel} .pop-title { font-weight: 600; font-size: 13.5px; color: var(--text); }`
    };
    return base + (extras[gType] || '');
  }

  async function renderLayoutSection() {
    ws.innerHTML = '<div class="loading-state">Yerleşim yükleniyor...</div>';
    try {
      const data = await apiGet('list_gadgets');
      const gadgets = data.gadgets;
      const schema = data.layout_schema || {
        is_custom_xml: false,
        theme_name: state.blog.theme_id || 'Contempo',
        sidebar_position: 'right',
        sections: [
          { id: 'header', storage_key: 'header', label: 'Üstbilgi', slot: 'header', has_header: true, allow_add: false },
          { id: 'nav', storage_key: 'nav', label: 'Üst Gezinme Menüsü', slot: 'nav', allow_add: true },
          { id: 'main', storage_key: 'main', label: 'Ana Gövde', slot: 'main', has_blog: true, allow_add: false },
          { id: 'sidebar', storage_key: 'sidebar', label: 'Kenar Çubuğu', slot: 'sidebar', allow_add: true },
          { id: 'footer', storage_key: 'footer', label: 'Altbilgi', slot: 'footer', allow_add: true }
        ]
      };
      const secs = schema.sections || [];
      const knownKeys = new Set(secs.map((z) => z.storage_key || z.id));
      const primarySidebarKey = (secs.find((z) => z.slot === 'sidebar') || {}).storage_key || 'sidebar';
      const bySec = (secKey) => gadgets.filter((g) => {
        const gs = String(g.section || 'sidebar').toLowerCase();
        if (gs === secKey) return true;
        // Fallback: orphan gadgets from another theme appear in the primary sidebar so nothing is lost
        if (secKey === primarySidebarKey && !knownKeys.has(gs) && gs !== 'header' && gs !== 'main') return true;
        return false;
      });

      const hasCustomStyle = (g) => {
        const c = g.config_arr || {};
        return !!(c.style_bg || c.style_text || c.style_title_color || c.style_border || c.style_border_style || c.style_padding || c.style_radius || c.style_shadow || c.custom_css);
      };

      const totalHiddenCount = gadgets.filter((g) => parseInt(g.is_visible, 10) === 0).length;
      // For huge themes (e.g. Jago Desain iMagz / Median UI with 150+ optional hidden slots), hide inactive widgets by default
      if (typeof state.layoutShowHidden === 'undefined') {
        state.layoutShowHidden = totalHiddenCount <= 15;
      }
      const showHidden = !!state.layoutShowHidden;

      const renderZoneList = (secKey, slot, allowAdd = true) => {
        const allList = bySec(secKey);
        const hiddenInSec = allList.filter((g) => parseInt(g.is_visible, 10) === 0).length;
        const list = showHidden ? allList : allList.filter((g) => parseInt(g.is_visible, 10) !== 0);
        return `
          <div>
            ${list.map((g, i) => {
              const cType = canonicalWidgetTypeJs(g.type);
              const domId = g.dom_id || (cType + g.id);
              const isVis = parseInt(g.is_visible, 10) !== 0;
              const styled = hasCustomStyle(g);
              return `
              <div class="gadget-box ${isVis ? '' : 'hidden-gadget'}">
                <div class="gadget-meta">
                  <strong>${esc(g.title || cType)}${styled ? '<span class="wd-styled-badge">CSS</span>' : ''}</strong>
                  <small>${esc(cType)}${isVis ? '' : ' · Gizli'}</small>
                </div>
                <div class="gadget-btns">
                  ${i > 0 ? `<button class="icon-btn sm" data-gmove="up" data-sec="${esc(secKey)}" data-gid="${g.id}" title="Yukarı taşı">${msIcon('arrow_up', 18)}</button>` : ''}
                  ${i < list.length - 1 ? `<button class="icon-btn sm" data-gmove="down" data-sec="${esc(secKey)}" data-gid="${g.id}" title="Aşağı taşı">${msIcon('arrow_down', 18)}</button>` : ''}
                  <button class="icon-btn sm" data-gtoggle="${g.id}" title="${isVis ? 'Gizle' : 'Göster'}">${msIcon(isVis ? 'visibility' : 'visibility_off', 18)}</button>
                  ${slot !== 'header' && slot !== 'nav' ? `<button class="icon-btn sm ${styled ? 'accent' : ''}" data-gdesign="${g.id}" title="Tasarım ve CSS">${msIcon('palette', 18)}</button>` : ''}
                  <button class="icon-btn sm" data-gedit="${g.id}" title="Düzenle">${msIcon('edit', 18)}</button>
                  <button class="icon-btn sm danger" data-gdel="${g.id}" title="Kalıcı olarak sil">${msIcon('delete', 17)}</button>
                </div>
              </div>
            `;
            }).join('')}
            ${(!showHidden && hiddenInSec > 0) ? `<div style="font-size:11.5px;color:var(--muted);padding:4px 2px 6px;">+${hiddenInSec} gizli widget · görmek için üstten "Gizlileri Göster"e tıklayın</div>` : ''}
            ${allowAdd ? `<button class="add-gadget-btn" data-gadd="${esc(secKey)}">${msIcon('add', 16)} Gadget Ekle</button>` : ''}
          </div>
        `;
      };

      const s = state.blog.settings_arr || {};
      const docUrl = (state.blogUrl || '/').replace(/\/$/, '') + '/documentation';
      const topZones = secs.filter((z) => z.slot === 'header' || z.slot === 'nav');
      const mainZones = secs.filter((z) => z.slot === 'main');
      const sideZones = secs.filter((z) => z.slot === 'sidebar');
      const footZones = secs.filter((z) => z.slot === 'footer');

      const renderZoneBox = (z, extraStyle = '') => {
        const key = z.storage_key || z.id;
        let inner = '';
        if (z.has_header) {
          inner += `
            <div class="gadget-box">
              <div class="gadget-meta"><strong>${esc(state.blog.title)}</strong><small>Başlık ve logo</small></div>
              <div class="gadget-btns">
                <button class="icon-btn sm" data-edit-header="1" title="Üstbilgiyi düzenle">${msIcon('edit', 18)}</button>
                <button class="icon-btn sm danger" data-del-core="Header" data-core-bid="${esc(z.header_widget_id || 'Header1')}" title="Üstbilgiyi kaldır">${msIcon('delete', 17)}</button>
              </div>
            </div>`;
        }
        if (z.has_blog) {
          inner += `
            <div class="gadget-box">
              <div class="gadget-meta">
                <strong>Blog Kayıtları</strong>
                <small>${s.posts_per_page || 7} yayın</small>
              </div>
              <div class="gadget-btns">
                <button class="icon-btn sm" data-edit-mainposts="1" title="Blog kayıtlarını düzenle">${msIcon('edit', 18)}</button>
                <button class="icon-btn sm danger" data-del-core="Blog" data-core-bid="${esc(z.blog_widget_id || 'Blog1')}" title="Blog kayıtlarını kaldır">${msIcon('delete', 17)}</button>
              </div>
            </div>`;
        }
        if ((!z.has_header && !z.has_blog) || bySec(key).length > 0 || z.allow_add !== false) {
          inner += renderZoneList(key, z.slot, z.allow_add !== false);
        }
        return `
          <div class="layout-zone" style="${extraStyle}">
            <div class="layout-zone-title">
              <span>${esc(z.label)}</span>
            </div>
            ${inner}
          </div>`;
      };

      const mainColHtml = `<div style="display:flex;flex-direction:column;gap:10px;">${mainZones.map((z) => renderZoneBox(z, 'margin-bottom:0;')).join('')}</div>`;
      const sideColHtml = `<div style="display:flex;flex-direction:column;gap:10px;">${sideZones.map((z) => renderZoneBox(z, 'margin-bottom:0;')).join('')}</div>`;
      const isLeftSide = schema.sidebar_position === 'left';
      const midGridClass = isLeftSide ? 'layout-grid-2 sidebar-left' : 'layout-grid-2';

      ws.innerHTML = `
        <div class="section-toolbar">
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <h2 style="margin:0;font-weight:400;">Yerleşim</h2>
            <span class="layout-theme-pill" style="--tp:${esc(schema.accent_color || '#ff5722')}">
              ${msIcon('brush', 14)} ${esc(schema.theme_name)} ${schema.is_custom_xml ? '· XML' : ''}
            </span>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            ${totalHiddenCount > 0 ? `<button type="button" class="btn-outline" id="toggleHiddenWidgetsBtn">${msIcon(showHidden ? 'visibility_off' : 'visibility', 16)} ${showHidden ? 'Gizlileri Gizle' : `Gizlileri Göster · ${totalHiddenCount}`}</button>` : ''}
            <button type="button" class="btn-outline" id="openGlobalWidgetDesignBtn">${msIcon('palette', 16)} Genel CSS</button>
            <a class="btn-outline" href="${esc(docUrl)}" target="_blank">${msIcon('menu_book', 16)} CSS Rehberi</a>
            <a class="btn-outline" href="${esc(state.blogUrl)}" target="_blank">${msIcon('open_in_new', 16)} Blog</a>
          </div>
        </div>
        <div class="layout-canvas">
          ${secs.length === 0 ? `
            <div class="card card-pad" style="text-align:center;color:var(--muted);margin:0;">
              Bu temada tanımlı <code>&lt;b:section&gt;</code> bölümü bulunmuyor. Tema → HTML Düzenle üzerinden bölüm ekleyebilirsiniz.
            </div>
          ` : `
            ${topZones.map((z) => renderZoneBox(z)).join('')}

            ${(mainZones.length || sideZones.length) ? `
            <div class="${midGridClass}">
              ${isLeftSide ? (sideColHtml + mainColHtml) : (mainColHtml + sideColHtml)}
            </div>` : ''}

            ${footZones.length > 1
              ? `<div class="layout-foot-grid">${footZones.map((z) => renderZoneBox(z, 'margin-bottom:0;')).join('')}</div>`
              : footZones.map((z) => renderZoneBox(z, 'margin-bottom:0;')).join('')}
          `}
        </div>
      `;

      // Header widget quick edit
      ws.querySelectorAll('[data-edit-header]').forEach((btn) => { btn.onclick = () => {
        openModal({
          title: 'Üstbilgi Yapılandırması',
          bodyHtml: `
            <div class="field"><label>Blog Başlığı</label><input type="text" id="hwTitle" value="${esc(state.blog.title)}"></div>
            <div class="field"><label>Blog Açıklaması</label><textarea id="hwDesc" rows="2">${esc(state.blog.description || '')}</textarea></div>
            <div class="field">
              <label>Cihazdan Logo Resmi Yükle — İsteğe bağlı</label>
              <input type="file" id="hwImgFile" accept="image/*">
              <div class="file-rename-box" id="hwImgRenameBox" style="display:none;">
                <img id="hwImgFilePrev" class="file-preview-thumb" src="" alt="" style="object-fit:contain;background:#fff;">
                <div class="file-rename-col">
                  <label for="hwImgCustomName">${msIcon('edit', 14)} <span>Kaydedilecek Dosya Adı</span></label>
                  <div class="file-rename-input-row">
                    <input type="text" id="hwImgCustomName" placeholder="logo">
                    <span class="file-ext-pill" id="hwImgExtPill">.png</span>
                  </div>
                </div>
              </div>
            </div>
            <div class="field"><label>veya Logo Resmi URL</label><input type="text" id="hwImg" value="${esc(s.header_image || '')}" placeholder="https://... veya yüklenen resim yolu"></div>
          `,
          footerHtml: `<button class="btn-outline" id="hwCancel">İptal</button><button class="btn-orange" id="hwSave">Kaydet</button>`
        });
        const hwFileIn = document.getElementById('hwImgFile');
        if (hwFileIn) {
          hwFileIn.onchange = () => {
            const f = hwFileIn.files && hwFileIn.files[0];
            const box = document.getElementById('hwImgRenameBox');
            if (!f || !box) { if (box) box.style.display = 'none'; return; }
            const parts = splitFileName(f.name);
            const customIn = document.getElementById('hwImgCustomName');
            const extEl = document.getElementById('hwImgExtPill');
            const prevEl = document.getElementById('hwImgFilePrev');
            if (customIn) customIn.value = parts.base;
            if (extEl) extEl.textContent = parts.ext || '';
            if (prevEl) prevEl.src = URL.createObjectURL(f);
            box.style.display = 'flex';
            if (customIn) { customIn.focus(); customIn.select(); }
          };
        }
        document.getElementById('hwCancel').onclick = closeModal;
        document.getElementById('hwSave').onclick = async () => {
          try {
            let finalHeaderImg = document.getElementById('hwImg').value.trim();
            if (hwFileIn && hwFileIn.files && hwFileIn.files[0]) {
              toast('Logo yükleniyor...');
              const customName = (document.getElementById('hwImgCustomName') || {}).value || '';
              const up = await uploadMediaWithName(hwFileIn.files[0], customName);
              finalHeaderImg = up.url;
            }
            const res = await apiPost('save_settings', {
              title: document.getElementById('hwTitle').value,
              description: document.getElementById('hwDesc').value,
              settings: { header_image: finalHeaderImg }
            });
            state.blog = res.blog;
            document.getElementById('currentBlogTitle').textContent = state.blog.title;
            closeModal();
            toast('Üstbilgi güncellendi.');
            renderLayoutSection();
          } catch (err) { toast(err.message); }
        };
      }; });

      // Delete core Header / Blog widget (works for both built-in themes and custom Blogger XML themes)
      ws.querySelectorAll('[data-del-core]').forEach((btn) => {
        btn.onclick = async () => {
          const coreType = btn.dataset.delCore;
          const coreBid = btn.dataset.coreBid || '';
          const label = coreType === 'Header' ? 'Üstbilgi' : 'Blog Kayıtları';
          const msg = schema.is_custom_xml
            ? `${label} bileşeni yerleşimden ve tema XML kodundan kaldırılsın mı? İstediğiniz zaman Gadget Ekle ile geri ekleyebilirsiniz, önceki sürüm Tema Geçmişi'ne yedeklenir.`
            : `${label} bileşeni yerleşimden kaldırılsın mı? İstediğiniz zaman Gadget Ekle ile geri ekleyebilirsiniz.`;
          if (!confirm(msg)) return;
          try {
            const res = await apiPost('delete_core_widget', { core_type: coreType, blogger_id: coreBid });
            if (res.blog) state.blog = res.blog;
            toast(label + ' kaldırıldı.');
            renderLayoutSection();
          } catch (err) { toast(err.message); }
        };
      });

      // Main Blog Posts widget config
      ws.querySelectorAll('[data-edit-mainposts]').forEach((btn) => { btn.onclick = () => {
        openModal({
          title: 'Blog Kayıtlarını Yapılandır',
          bodyHtml: `
            <div class="field"><label>Ana sayfadaki yayın sayısı</label><input type="number" min="1" max="50" id="mpCount" value="${s.posts_per_page || 7}"></div>
            <div class="field"><label>Devamını oku bağlantısı metni</label><input type="text" id="mpMore" value="${esc(s.read_more_text || 'Devamını oku')}"></div>
            <div class="field">
              <label class="choice-row"><input type="checkbox" id="mpAuthor" ${s.show_author ? 'checked' : ''}><span>Yazar adını göster</span></label>
              <label class="choice-row"><input type="checkbox" id="mpDate" ${s.show_date ? 'checked' : ''}><span>Yayın tarihini göster</span></label>
              <label class="choice-row"><input type="checkbox" id="mpShare" ${s.show_share ? 'checked' : ''}><span>Paylaşım düğmelerini göster</span></label>
            </div>
          `,
          footerHtml: `<button class="btn-outline" id="mpCancel">İptal</button><button class="btn-orange" id="mpSave">Kaydet</button>`
        });
        document.getElementById('mpCancel').onclick = closeModal;
        document.getElementById('mpSave').onclick = async () => {
          const res = await apiPost('save_settings', {
            settings: {
              posts_per_page: parseInt(document.getElementById('mpCount').value, 10) || 7,
              read_more_text: document.getElementById('mpMore').value.trim() || 'Devamını oku',
              show_author: document.getElementById('mpAuthor').checked ? 1 : 0,
              show_date: document.getElementById('mpDate').checked ? 1 : 0,
              show_share: document.getElementById('mpShare').checked ? 1 : 0
            }
          });
          state.blog = res.blog;
          closeModal();
          toast('Blog kayıtları ayarlandı.');
          renderLayoutSection();
        };
      }; });

      // Add Gadget Catalog
      ws.querySelectorAll('[data-gadd]').forEach((btn) => {
        btn.onclick = () => {
          const sec = btn.dataset.gadd;
          openModal({
            title: 'Gadget Ekle — ' + sec.toUpperCase(),
            wide: true,
            bodyHtml: `<div class="gadget-catalog">${GADGET_CATALOG.map((gc) => `
              <button type="button" class="gadget-pick" data-pick-type="${gc.type}">
                <strong style="display:flex;align-items:center;gap:7px;">${msIcon(gc.icon || 'widgets', 17)} ${esc(gc.name)}</strong>
                <small>${esc(gc.desc)}</small>
              </button>
            `).join('')}</div>`,
            footerHtml: `<button class="btn-outline" id="gcClose">Kapat</button>`
          });
          document.getElementById('gcClose').onclick = closeModal;
          modalBody.querySelectorAll('[data-pick-type]').forEach((pick) => {
            pick.onclick = async () => {
              const t = pick.dataset.pickType;
              if (t === 'Header' || t === 'Blog') {
                try {
                  const res = await apiPost('save_gadget', {
                    id: 0,
                    section: sec,
                    type: t,
                    title: t === 'Header' ? (state.blog.title || 'Üstbilgi') : 'Blog Kayıtları',
                    is_visible: 1,
                    config: {}
                  });
                  if (res.blog) state.blog = res.blog;
                  closeModal();
                  toast((t === 'Header' ? 'Üstbilgi' : 'Blog Kayıtları') + ' eklendi!' + (res.xml_synced ? ' · Tema XML güncellendi' : ''));
                  renderLayoutSection();
                } catch (err) { toast(err.message); }
                return;
              }
              const info = GADGET_CATALOG.find((x) => x.type === t);
              openGadgetEditor({ id: 0, section: sec, type: t, title: info.name, is_visible: 1, config_arr: {} });
            };
          });
        };
      });

      // Global Widget Design Studio & Hidden Widgets Filter
      const toggleHidBtn = document.getElementById('toggleHiddenWidgetsBtn');
      if (toggleHidBtn) {
        toggleHidBtn.onclick = () => {
          state.layoutShowHidden = !state.layoutShowHidden;
          renderLayoutSection();
        };
      }
      document.getElementById('openGlobalWidgetDesignBtn').onclick = openGlobalWidgetStyleModal;

      // Quick visibility toggle
      ws.querySelectorAll('[data-gtoggle]').forEach((btn) => {
        btn.onclick = async () => {
          const g = gadgets.find((x) => parseInt(x.id, 10) === parseInt(btn.dataset.gtoggle, 10));
          if (!g) return;
          const nextVis = parseInt(g.is_visible, 10) !== 0 ? 0 : 1;
          try {
            const res = await apiPost('save_gadget', {
              id: g.id,
              section: g.section,
              type: canonicalWidgetTypeJs(g.type),
              title: g.title || '',
              is_visible: nextVis,
              config: g.config_arr || {}
            });
            if (res.blog) state.blog = res.blog;
            toast((nextVis ? 'Widget gösteriliyor.' : 'Widget gizlendi.') + (res.xml_synced ? ' · Tema XML güncellendi' : ''));
            renderLayoutSection();
          } catch (err) { toast(err.message); }
        };
      });

      // Edit existing gadget (general tab or direct design tab)
      ws.querySelectorAll('[data-gedit]').forEach((btn) => {
        btn.onclick = () => {
          const g = gadgets.find((x) => parseInt(x.id, 10) === parseInt(btn.dataset.gedit, 10));
          if (g) openGadgetEditor(g, 'general');
        };
      });
      ws.querySelectorAll('[data-gdesign]').forEach((btn) => {
        btn.onclick = () => {
          const g = gadgets.find((x) => parseInt(x.id, 10) === parseInt(btn.dataset.gdesign, 10));
          if (g) openGadgetEditor(g, 'design');
        };
      });

      // Delete gadget (also removes <b:widget> from active custom XML theme!)
      ws.querySelectorAll('[data-gdel]').forEach((btn) => {
        btn.onclick = async () => {
          const msg = schema.is_custom_xml
            ? 'Bu widget hem yerleşimden hem de tema XML kodundan kalıcı olarak silinsin mi? Önceki tema sürümü Geçmiş\'e yedeklenir.'
            : 'Bu gadget kaldırılsın mı?';
          if (!confirm(msg)) return;
          try {
            const res = await apiPost('delete_gadget', { id: parseInt(btn.dataset.gdel, 10) });
            if (res.blog) state.blog = res.blog;
            toast(res.xml_synced ? 'Widget yerleşimden ve tema XML kodundan silindi.' : 'Gadget kaldırıldı.');
            renderLayoutSection();
          } catch (err) { toast(err.message); }
        };
      });

      // Reorder gadget
      ws.querySelectorAll('[data-gmove]').forEach((btn) => {
        btn.onclick = async () => {
          const sec = btn.dataset.sec;
          const gid = parseInt(btn.dataset.gid, 10);
          const dir = btn.dataset.gmove;
          const allSec = bySec(sec);
          const activeList = showHidden ? allSec : allSec.filter((x) => parseInt(x.is_visible, 10) !== 0);
          const visIds = activeList.map((x) => parseInt(x.id, 10));
          const idx = visIds.indexOf(gid);
          const swap = dir === 'up' ? idx - 1 : idx + 1;
          if (swap < 0 || swap >= visIds.length) return;
          [visIds[idx], visIds[swap]] = [visIds[swap], visIds[idx]];
          let vi = 0;
          const ids = allSec.map((x) => ((!showHidden && parseInt(x.is_visible, 10) === 0) ? parseInt(x.id, 10) : visIds[vi++]));
          const res = await apiPost('reorder_gadgets', { order: ids });
          if (res.blog) state.blog = res.blog;
          toast(res.xml_synced ? 'Sıralama tema XML koduna da işlendi.' : 'Sıralama kaydedildi.');
          renderLayoutSection();
        };
      });
    } catch (err) { ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`; }
  }

  // Simplified Global Widget CSS Modal (shows current active default widget CSS!)
  function openGlobalWidgetStyleModal() {
    const s = state.blog.settings_arr || {};
    const cur = (s.widget_global_style && typeof s.widget_global_style === 'object') ? s.widget_global_style : {};
    const defaultGlobalCss = `/* Tüm Kenar Çubuğu Widgetları — Aktif Varsayılan CSS */
.sidebar {
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.sidebar .widget {
  background: var(--surface);
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 16px 18px;
  box-shadow: 0 1px 2px rgba(0, 0, 0, .05);
}
.sidebar .widget .widget-title {
  margin: 0 0 12px;
  font-size: 13.5px;
  font-weight: 700;
  text-transform: uppercase;
  color: var(--muted);
  padding-bottom: 7px;
  border-bottom: 1px solid var(--border);
}`;
    const currentCssVal = (cur.custom_css && cur.custom_css.trim()) ? cur.custom_css : defaultGlobalCss;

    openModal({
      title: 'Genel Widget CSS Tasarımı',
      wide: true,
      bodyHtml: `
        <div class="field">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;gap:8px;">
            <label style="margin:0;">Genel Widget CSS</label>
            <button type="button" class="btn-outline btn-sm" id="gwLoadDefBtn">${msIcon('history', 15)} Varsayılanı Yükle</button>
          </div>
          <textarea id="gwCustomCss" class="code-textarea" style="min-height:240px;">${esc(currentCssVal)}</textarea>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="gwReset">Sıfırla</button><button class="btn-outline" id="gwCancel">İptal</button><button class="btn-orange" id="gwSave">Kaydet</button>`
    });
    document.getElementById('gwLoadDefBtn').onclick = () => {
      document.getElementById('gwCustomCss').value = defaultGlobalCss;
    };
    document.getElementById('gwCancel').onclick = closeModal;
    document.getElementById('gwReset').onclick = async () => {
      try {
        const res = await apiPost('save_settings', { settings: { widget_global_style: {} } });
        state.blog = res.blog;
        closeModal();
        toast('Genel widget CSS sıfırlandı.');
      } catch (err) { toast(err.message); }
    };
    document.getElementById('gwSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: { widget_global_style: { custom_css: document.getElementById('gwCustomCss').value } }
        });
        state.blog = res.blog;
        closeModal();
        toast('Genel widget CSS kaydedildi!');
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openGadgetEditor(g, initialTab = 'general') {
    const cfg = g.config_arr || {};
    const gType = canonicalWidgetTypeJs(g.type);
    const domId = g.dom_id || (gType + (g.id || '1'));
    let extraFields = '';
    if (gType === 'HTML' || gType === 'AdSense') {
      extraFields = `<div class="field"><label>HTML / JavaScript İçeriği</label><textarea id="gContent" class="code-textarea" style="min-height:180px;">${esc(cfg.content || '')}</textarea></div>`;
    } else if (gType === 'Text' || gType === 'Attribution') {
      extraFields = `<div class="field"><label>${gType === 'Attribution' ? 'Telif Hakkı / Altbilgi HTML' : 'Metin / HTML İçeriği'}</label><textarea id="gContent" rows="5">${esc(cfg.content || '')}</textarea></div>`;
    } else if (gType === 'Image') {
      extraFields = `
        <div class="field">
          <label>Cihazdan Resim Yükle — İsteğe bağlı</label>
          <input type="file" id="gImgFile" accept="image/*">
          <div class="file-rename-box" id="gImgRenameBox" style="display:none;">
            <img id="gImgFilePrev" class="file-preview-thumb" src="" alt="">
            <div class="file-rename-col">
              <label for="gImgCustomName">${msIcon('edit', 14)} <span>Kaydedilecek Dosya Adı</span></label>
              <div class="file-rename-input-row">
                <input type="text" id="gImgCustomName" placeholder="dosya-adi">
                <span class="file-ext-pill" id="gImgExtPill">.png</span>
              </div>
            </div>
          </div>
        </div>
        <div class="field"><label>veya Resim URL</label><input type="text" id="gImgUrl" value="${esc(cfg.image_url || '')}" placeholder="https://..."></div>
        <div class="field"><label>Bağlantı URL — İsteğe bağlı</label><input type="text" id="gLink" value="${esc(cfg.link || '')}"></div>
        <div class="field"><label>Altyazı</label><input type="text" id="gCaption" value="${esc(cfg.caption || '')}"></div>
      `;
    } else if (gType === 'Label') {
      extraFields = `
        <div class="field">
          <label>Görünüm Biçimi</label>
          <select id="gLblDisplay">
            <option value="cloud" ${(cfg.display || 'cloud') === 'cloud' ? 'selected' : ''}>Bulut</option>
            <option value="list" ${cfg.display === 'list' ? 'selected' : ''}>Liste</option>
            <option value="dropdown" ${cfg.display === 'dropdown' ? 'selected' : ''}>Açılır Menü</option>
          </select>
        </div>
        <div class="field">
          <label>Sıralama</label>
          <select id="gLblSort">
            <option value="alpha" ${(cfg.sort || 'alpha') === 'alpha' ? 'selected' : ''}>Alfabetik</option>
            <option value="freq" ${cfg.sort === 'freq' ? 'selected' : ''}>Yayın sayısına göre</option>
          </select>
        </div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gLblCount" ${cfg.show_count !== false ? 'checked' : ''}><span>Kategori başına yayın sayısını göster</span></label>
        </div>
      `;
    } else if (gType === 'PopularPosts') {
      extraFields = `
        <div class="color-grid">
          <div class="field"><label>Gösterilecek yayın sayısı</label><input type="number" min="1" max="10" id="gCount" value="${cfg.count || 5}"></div>
          <div class="field">
            <label>Zaman Aralığı</label>
            <select id="gPopPeriod">
              <option value="all" ${(cfg.period || 'all') === 'all' ? 'selected' : ''}>Tüm zamanlar</option>
              <option value="30d" ${cfg.period === '30d' ? 'selected' : ''}>Son 30 gün</option>
              <option value="7d" ${cfg.period === '7d' ? 'selected' : ''}>Son 7 gün</option>
            </select>
          </div>
        </div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gRank" ${cfg.show_rank ? 'checked' : ''}><span>Sıra rozetini göster · #1, #2, #3</span></label>
          <label class="choice-row"><input type="checkbox" id="gThumb" ${cfg.show_thumbnail !== false ? 'checked' : ''}><span>Küçük resim göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gSnip" ${cfg.show_snippet !== false ? 'checked' : ''}><span>Kısa özet göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gViews" ${cfg.show_views ? 'checked' : ''}><span>Görüntüleme sayısını göster</span></label>
        </div>
      `;
    } else if (gType === 'RecentPosts' || gType === 'RandomPosts') {
      extraFields = `
        <div class="field"><label>Gösterilecek yayın sayısı</label><input type="number" min="1" max="12" id="gCount" value="${cfg.count || 5}"></div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gThumb" ${cfg.show_thumbnail ? 'checked' : ''}><span>Küçük resim göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gDate" ${cfg.show_date !== false ? 'checked' : ''}><span>Yayın tarihini göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gCatTag" ${cfg.show_category ? 'checked' : ''}><span>İlk kategori rozetini göster</span></label>
        </div>
      `;
    } else if (gType === 'FeaturedPost') {
      const fpMode = cfg.selection_mode || (cfg.post_id ? 'manual' : 'latest');
      extraFields = `
        <div class="field">
          <label>Yayın Seçim Modu</label>
          <select id="gFpMode">
            <option value="latest" ${fpMode === 'latest' ? 'selected' : ''}>Otomatik — En son yayın</option>
            <option value="popular" ${fpMode === 'popular' ? 'selected' : ''}>Otomatik — En çok okunan yayın</option>
            <option value="category" ${fpMode === 'category' ? 'selected' : ''}>Belirli kategoriden en son yayın</option>
            <option value="manual" ${fpMode === 'manual' ? 'selected' : ''}>Belirli bir yayın seç</option>
          </select>
        </div>
        <div class="field" id="gFpCatWrap" style="display:${fpMode === 'category' ? 'block' : 'none'};">
          <label>Kategori</label>
          <select id="gFpCat"><option value="">Yükleniyor...</option></select>
        </div>
        <div class="field" id="gFpPostWrap" style="display:${fpMode === 'manual' ? 'block' : 'none'};">
          <label>Öne Çıkarılacak Yayın</label>
          <select id="gFpPostSel"><option value="0">Yükleniyor...</option></select>
        </div>
        <div class="field"><label>Üst Rozet Metni — İsteğe bağlı</label><input type="text" id="gFpBadge" value="${esc(cfg.badge_text || '')}" placeholder="Örn: Öne Çıkan"></div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gThumb" ${cfg.show_image !== false ? 'checked' : ''}><span>Kapak veya YouTube görselini göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gFpTitle" ${cfg.show_title !== false ? 'checked' : ''}><span>Yayın başlığını göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gFpMeta" ${cfg.show_meta !== false ? 'checked' : ''}><span>Yazar, tarih ve kategorileri göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gSnip" ${cfg.show_snippet !== false ? 'checked' : ''}><span>Özet metni göster</span></label>
        </div>
      `;
    } else if (gType === 'RecentComments') {
      extraFields = `
        <div class="field"><label>Gösterilecek yorum sayısı</label><input type="number" min="1" max="10" id="gCount" value="${cfg.count || 5}"></div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gRcAv" ${cfg.show_avatar !== false ? 'checked' : ''}><span>Profil fotoğrafı veya baş harf avatarı göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gRcDate" ${cfg.show_date !== false ? 'checked' : ''}><span>Yorum tarihini göster</span></label>
        </div>
      `;
    } else if (gType === 'BlogArchive') {
      extraFields = `
        <div class="field">
          <label>Arşiv Görünümü</label>
          <select id="gArchStyle">
            <option value="tree" ${(cfg.style || 'tree') === 'tree' ? 'selected' : ''}>Hiyerarşi — Yıl ve Ay Ağacı</option>
            <option value="dropdown" ${cfg.style === 'dropdown' ? 'selected' : ''}>Açılır Menü</option>
          </select>
        </div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gArchCount" ${cfg.show_count !== false ? 'checked' : ''}><span>Yayın sayısını göster</span></label>
        </div>
      `;
    } else if (gType === 'SocialLinks') {
      extraFields = `
        <div class="field">
          <label>Görünüm Biçimi</label>
          <select id="gSocMode">
            <option value="icons" ${(cfg.display_mode || 'icons') === 'icons' ? 'selected' : ''}>Yuvarlak İkonlar</option>
            <option value="pills" ${cfg.display_mode === 'pills' ? 'selected' : ''}>İkon ve Platform Adı</option>
          </select>
        </div>
        <div class="color-grid">
          <div class="field"><label>X / Twitter URL</label><input type="url" id="gSocTwitter" value="${esc(cfg.twitter || '')}" placeholder="https://x.com/..."></div>
          <div class="field"><label>Instagram URL</label><input type="url" id="gSocInstagram" value="${esc(cfg.instagram || '')}" placeholder="https://instagram.com/..."></div>
          <div class="field"><label>YouTube URL</label><input type="url" id="gSocYoutube" value="${esc(cfg.youtube || '')}" placeholder="https://youtube.com/..."></div>
          <div class="field"><label>GitHub URL</label><input type="url" id="gSocGithub" value="${esc(cfg.github || '')}" placeholder="https://github.com/..."></div>
          <div class="field"><label>LinkedIn URL</label><input type="url" id="gSocLinkedin" value="${esc(cfg.linkedin || '')}"></div>
          <div class="field"><label>Telegram URL</label><input type="url" id="gSocTelegram" value="${esc(cfg.telegram || '')}"></div>
          <div class="field"><label>TikTok URL</label><input type="url" id="gSocTiktok" value="${esc(cfg.tiktok || '')}"></div>
          <div class="field"><label>WhatsApp URL</label><input type="url" id="gSocWhatsapp" value="${esc(cfg.whatsapp || '')}"></div>
        </div>
      `;
    } else if (gType === 'ContactForm') {
      extraFields = `
        <div class="field"><label>Gönder Düğmesi Metni</label><input type="text" id="gCfBtn" value="${esc(cfg.button_text || 'Gönder')}"></div>
        <div class="field"><label>Alıcı E-posta — İsteğe bağlı</label><input type="email" id="gCfRecipient" value="${esc(cfg.recipient_email || '')}" placeholder="Boşsa varsayılan yönetici e-postası kullanılır"></div>
      `;
    } else if (gType === 'Stats') {
      extraFields = `
        <div class="field"><label>Görünüm Stili</label><select id="gStStyle"><option value="digits" ${cfg.style !== 'card' ? 'selected' : ''}>Dijital Sayaç</option><option value="card" ${cfg.style === 'card' ? 'selected' : ''}>Modern Kart</option></select></div>
        <div class="field"><label>Alt Açıklama</label><input type="text" id="gStLabel" value="${esc(cfg.label || 'Toplam görüntüleme')}"></div>
        <div class="field"><label class="choice-row"><input type="checkbox" id="gStDetails" ${cfg.show_details ? 'checked' : ''}><span>Modern kartta Bugün ve Yayın sayısını da göster</span></label></div>
      `;
    } else if (gType === 'LinkList') {
      const lines = (cfg.links || []).map((l) => `${l.label} | ${l.url}`).join('\n');
      extraFields = `<div class="field"><label>Bağlantılar — Her satırda: Başlık | https://url</label><textarea id="gLinks" rows="5" placeholder="Google | https://google.com">${esc(lines)}</textarea></div>`;
    } else if (gType === 'PageList') {
      const lines = (cfg.links || []).map((l) => `${l.label || l.title || ''} | ${l.url || l.href || ''}`).join('\n');
      extraFields = `
        <div class="field"><label class="choice-row"><input type="checkbox" id="gShowHome" ${cfg.show_home !== false ? 'checked' : ''}><span>Ana Sayfa bağlantısını göster</span></label></div>
        <div class="field"><label>Özel Sayfa / Menü Bağlantıları — İsteğe bağlı, her satırda: Başlık | URL</label><textarea id="gPageLinks" rows="5" placeholder="Boş bırakılırsa yayınlanan sayfalar otomatik listelenir.\nAna Sayfa | /\nHakkımızda | /p/hakkimizda.html">${esc(lines)}</textarea></div>
      `;
    } else if (gType === 'TextList') {
      const itemsText = (cfg.items || []).join('\n');
      extraFields = `<div class="field"><label>Liste Öğeleri — Her satırda bir öğe</label><textarea id="gTextItems" rows="5" placeholder="Menu\nSearch\nDark">${esc(itemsText)}</textarea></div>`;
    } else if (gType === 'FollowByEmail') {
      extraFields = `
        <div class="field"><label>Açıklama Metni — İsteğe bağlı</label><input type="text" id="gFeDesc" value="${esc(cfg.description || '')}" placeholder="İsteğe bağlı kısa açıklama..."></div>
        <div class="field"><label>E-posta Alanı Yer Tutucusu</label><input type="text" id="gFePh" value="${esc(cfg.placeholder || '')}" placeholder="E-posta adresiniz..."></div>
        <div class="field"><label>Düğme Metni</label><input type="text" id="gFeBtn" value="${esc(cfg.button_text || '')}" placeholder="Abone Ol"></div>
        <div class="field"><label class="choice-row"><input type="checkbox" id="gFeSubCnt" ${cfg.show_subscriber_count ? 'checked' : ''}><span>Aktif abone sayısı rozetini göster</span></label></div>
      `;
    } else if (gType === 'TableOfContents') {
      extraFields = `<p style="color:var(--muted);font-size:13px;">Bu widget tekil yayın ve sayfalardaki <code>H2</code> ve <code>H3</code> başlıklarını otomatik olarak tarar ve tıklanabilir içindekiler tablosu oluşturur.</p>`;
    } else if (gType === 'Quote') {
      extraFields = `
        <div class="field"><label>Alıntı Metni</label><textarea id="gQtText" rows="3" placeholder="İlham veren bir söz yazın...">${esc(cfg.quote_text || '')}</textarea></div>
        <div class="color-grid">
          <div class="field"><label>Yazar veya Kaynak</label><input type="text" id="gQtAuthor" value="${esc(cfg.author || '')}" placeholder="Örn: Mustafa Kemal Atatürk"></div>
          <div class="field"><label>Kaynak URL — İsteğe bağlı</label><input type="url" id="gQtUrl" value="${esc(cfg.source_url || '')}" placeholder="https://..."></div>
        </div>
      `;
    } else if (gType === 'Countdown') {
      extraFields = `
        <div class="field"><label>Hedef Tarih ve Saat</label><input type="datetime-local" id="gCdDate" value="${esc((cfg.target_date || '').replace(' ', 'T').slice(0, 16))}"></div>
        <div class="field"><label>Süre Dolduğunda Gösterilecek Mesaj</label><input type="text" id="gCdDone" value="${esc(cfg.done_text || '')}" placeholder="Süre doldu"></div>
      `;
    } else if (gType === 'CategoryPosts') {
      extraFields = `
        <div class="field"><label>Kategori</label><select id="gCpCat"><option value="">Yükleniyor...</option></select></div>
        <div class="field"><label>Gösterilecek yayın sayısı</label><input type="number" min="1" max="10" id="gCount" value="${cfg.count || 5}"></div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gThumb" ${cfg.show_thumbnail !== false ? 'checked' : ''}><span>Küçük resim göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gDate" ${cfg.show_date !== false ? 'checked' : ''}><span>Yayın tarihini göster</span></label>
        </div>
      `;
    } else if (gType === 'VideoEmbed') {
      extraFields = `
        <div class="field"><label>YouTube veya Vimeo Bağlantısı</label><input type="url" id="gVidUrl" value="${esc(cfg.video_url || '')}" placeholder="https://www.youtube.com/watch?v=..."></div>
        <div class="field"><label>Altyazı — İsteğe bağlı</label><input type="text" id="gVidCap" value="${esc(cfg.caption || '')}" placeholder="Kısa video açıklaması"></div>
      `;
    } else if (gType === 'ReadingStats') {
      extraFields = `
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gRsPosts" ${cfg.show_posts !== false ? 'checked' : ''}><span>Yayın sayısını göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gRsCats" ${cfg.show_categories !== false ? 'checked' : ''}><span>Kategori sayısını göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gRsComments" ${cfg.show_comments !== false ? 'checked' : ''}><span>Yorum sayısını göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gRsSubs" ${cfg.show_subscribers !== false ? 'checked' : ''}><span>Abone sayısını göster</span></label>
        </div>
      `;
    } else if (gType === 'AuthorList') {
      extraFields = `
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gAuBio" ${cfg.show_bio !== false ? 'checked' : ''}><span>Yazar biyografisini göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gAuCnt" ${cfg.show_count !== false ? 'checked' : ''}><span>Yayın sayısını göster</span></label>
        </div>
      `;
    } else if (gType === 'AudioEmbed') {
      extraFields = `
        <div class="field"><label>Ses Dosyası · MP3/OGG veya Spotify / SoundCloud URL</label><input type="url" id="gAuUrl" value="${esc(cfg.audio_url || '')}" placeholder="https://open.spotify.com/episode/... veya https://.../bolum.mp3"></div>
        <div class="color-grid">
          <div class="field"><label>Parça / Bölüm Adı — MP3 için</label><input type="text" id="gAuTitle" value="${esc(cfg.track_title || '')}" placeholder="Örn: 12. Bölüm"></div>
          <div class="field"><label>Alt Başlık — İsteğe bağlı</label><input type="text" id="gAuSub" value="${esc(cfg.subtitle || '')}" placeholder="Podcast Serisi"></div>
        </div>
        <div class="field"><label>Kapak Görseli URL — İsteğe bağlı</label><input type="url" id="gAuCover" value="${esc(cfg.cover_url || '')}" placeholder="https://..."></div>
      `;
    } else if (gType === 'Playlist') {
      const plLines = (cfg.items || []).map((it) => {
        if (typeof it === 'string') return it;
        const parts = [];
        if (it.title) parts.push(it.title);
        if (it.url) parts.push(it.url);
        if (it.artist) parts.push(it.artist);
        return parts.join(' | ');
      }).join('\n');
      const plLoop = cfg.loop_mode || 'all';
      const plTheme = cfg.theme_mode || 'auto';
      extraFields = `
        <div class="field">
          <label>Hızlı Parça / Video Ekle (YouTube, Spotify, SoundCloud, Vimeo, MP3/MP4)</label>
          <div class="pl-quick-add">
            <input type="text" id="gPlQuickTitle" placeholder="Parça başlığı (isteğe bağlı)">
            <input type="url" id="gPlQuickUrl" placeholder="https://youtu.be/... veya https://open.spotify.com/track/...">
            <button type="button" class="btn-outline btn-sm" id="gPlQuickAddBtn">+ Ekle</button>
          </div>
        </div>
        <div class="field">
          <label>Oynatma Listesi — Her satırda: <code>URL</code> veya <code>Başlık | URL | Sanatçı</code></label>
          <textarea id="gPlItems" rows="6" placeholder="Lo-Fi Chill | https://www.youtube.com/watch?v=... | Sanatçı\nSpotify Parça | https://open.spotify.com/track/...\nhttps://site.com/muzik.mp3">${esc(plLines)}</textarea>
        </div>
        <div class="color-grid">
          <div class="field">
            <label>Döngü Modu</label>
            <select id="gPlLoop">
              <option value="all" ${plLoop === 'all' ? 'selected' : ''}>Tüm Liste Döngüde</option>
              <option value="one" ${plLoop === 'one' ? 'selected' : ''}>Tek Parça Döngüde</option>
              <option value="none" ${plLoop === 'none' ? 'selected' : ''}>Döngü Kapalı</option>
            </select>
          </div>
          <div class="field">
            <label>Oynatıcı Teması</label>
            <select id="gPlTheme">
              <option value="auto" ${plTheme === 'auto' ? 'selected' : ''}>Blog Temasına Uyumlu</option>
              <option value="dark" ${plTheme === 'dark' ? 'selected' : ''}>Koyu Oynatıcı</option>
            </select>
          </div>
        </div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gPlAutoLoad" ${cfg.autoplay_on_load !== false ? 'checked' : ''}><span>Sayfa açılınca otomatik oynat</span></label>
          <label class="choice-row"><input type="checkbox" id="gPlAutoNext" ${cfg.autoplay_next !== false ? 'checked' : ''}><span>Parça bitince sıradakine geç</span></label>
          <label class="choice-row"><input type="checkbox" id="gPlShuffle" ${cfg.shuffle ? 'checked' : ''}><span>Karışık sırada başlat</span></label>
          <label class="choice-row"><input type="checkbox" id="gPlShowList" ${cfg.show_list !== false ? 'checked' : ''}><span>Listeyi göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gPlCompact" ${cfg.compact ? 'checked' : ''}><span>Kompakt görünüm</span></label>
        </div>
      `;
    } else if (gType === 'Payment') {
      const pMode = cfg.mode || 'fixed';
      const pCur = cfg.currency || 'TRY';
      const presetsStr = Array.isArray(cfg.preset_amounts) ? cfg.preset_amounts.join(', ') : (cfg.preset_amounts || '50, 100, 250, 500');
      const allowedList = Array.isArray(cfg.allowed_gateways) ? cfg.allowed_gateways : [];
      const allGwChoices = [
        ['iyzico', 'iyzico'], ['paytr', 'PayTR'], ['shopier', 'Shopier'], ['papara', 'Papara'],
        ['bank_transfer', 'IBAN / FAST'], ['stripe', 'Stripe'], ['paypal', 'PayPal'], ['coinbase', 'Kripto']
      ];
      extraFields = `
        <div class="color-grid">
          <div class="field">
            <label>Mod</label>
            <select id="gPayMode">
              <option value="fixed" ${pMode === 'fixed' ? 'selected' : ''}>Sabit Tutar</option>
              <option value="donation" ${pMode === 'donation' ? 'selected' : ''}>Bağış</option>
              <option value="custom" ${pMode === 'custom' ? 'selected' : ''}>Serbest Tutar</option>
            </select>
          </div>
          <div class="field">
            <label>Para Birimi</label>
            <select id="gPayCurrency">
              <option value="TRY" ${pCur === 'TRY' ? 'selected' : ''}>TRY (₺)</option>
              <option value="USD" ${pCur === 'USD' ? 'selected' : ''}>USD ($)</option>
              <option value="EUR" ${pCur === 'EUR' ? 'selected' : ''}>EUR (€)</option>
              <option value="GBP" ${pCur === 'GBP' ? 'selected' : ''}>GBP (£)</option>
            </select>
          </div>
        </div>
        <div class="color-grid">
          <div class="field"><label>Başlık</label><input type="text" id="gPayItem" value="${esc(cfg.item_name || '')}" placeholder="Örn: Destek / E-Kitap"></div>
          <div class="field"><label>Tutar</label><input type="number" min="1" step="0.01" id="gPayAmt" value="${cfg.amount || 100}"></div>
        </div>
        <div class="color-grid">
          <div class="field"><label>Buton</label><input type="text" id="gPayBtn" value="${esc(cfg.button_text || 'Öde')}"></div>
          <div class="field"><label>Bağış Seçenekleri</label><input type="text" id="gPayPresets" value="${esc(presetsStr)}" placeholder="50, 100, 250, 500"></div>
        </div>
        <div class="field"><label>Açıklama (isteğe bağlı)</label><input type="text" id="gPayDesc" value="${esc(cfg.description || '')}" placeholder="Kısa not..."></div>
        <div class="field">
          <label>Yöntemler (boş = tüm aktifler)</label>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;">
            ${allGwChoices.map(([gid, glbl]) => `<label class="choice-row"><input type="checkbox" class="g-pay-gw-chk" value="${gid}" ${allowedList.includes(gid) ? 'checked' : ''}><span>${esc(glbl)}</span></label>`).join('')}
          </div>
        </div>
        <div class="field"><label class="choice-row"><input type="checkbox" id="gPayNote" ${cfg.require_note ? 'checked' : ''}><span>Not alanı göster</span></label></div>
      `;
    } else if (gType === 'QuickLinks') {
      const qlLines = (cfg.links || []).map((l) => `${l.label || ''} | ${l.url || ''}${l.desc ? ' | ' + l.desc : ''}`).join('\n');
      extraFields = `<div class="field"><label>Hızlı Kartlar — Her satırda: Başlık | URL | Kısa Açıklama</label><textarea id="gQLinks" rows="5" placeholder="Dokümantasyon | https://ornek.com/docs | Başlangıç rehberi\nİletişim | https://ornek.com/iletisim | Bize ulaşın">${esc(qlLines)}</textarea></div>`;
    } else if (gType === 'ProgressBar') {
      const pbMode = cfg.mode || 'manual';
      extraFields = `
        <div class="field">
          <label>Veri Kaynağı</label>
          <select id="gPbMode">
            <option value="manual" ${pbMode === 'manual' ? 'selected' : ''}>Manuel Değer</option>
            <option value="auto_posts" ${pbMode === 'auto_posts' ? 'selected' : ''}>Otomatik — Yayınlanan Yazı Sayısı</option>
            <option value="auto_subscribers" ${pbMode === 'auto_subscribers' ? 'selected' : ''}>Otomatik — Aktif Abone Sayısı</option>
          </select>
        </div>
        <div class="field"><label>Hedef Etiketi</label><input type="text" id="gPbLabel" value="${esc(cfg.label || 'Hedef')}" placeholder="Örn: 2026 Yayın Hedefi"></div>
        <div class="color-grid">
          <div class="field" id="gPbCurWrap" style="display:${pbMode === 'manual' ? 'block' : 'none'};"><label>Mevcut Değer</label><input type="number" min="0" id="gPbCur" value="${cfg.current ?? 0}"></div>
          <div class="field"><label>Hedef Değer</label><input type="number" min="1" id="gPbTarget" value="${cfg.target || 100}"></div>
        </div>
        <div class="field"><label>Birim — İsteğe bağlı</label><input type="text" id="gPbUnit" value="${esc(cfg.unit || '')}" placeholder="Örn: yayın, abone, TL"></div>
      `;
    } else if (gType === 'RelatedPosts') {
      extraFields = `
        <div class="field"><label>Gösterilecek benzer yayın sayısı</label><input type="number" min="1" max="8" id="gCount" value="${cfg.count || 4}"></div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="gThumb" ${cfg.show_thumbnail !== false ? 'checked' : ''}><span>Küçük resim göster</span></label>
          <label class="choice-row"><input type="checkbox" id="gDate" ${cfg.show_date !== false ? 'checked' : ''}><span>Yayın tarihini göster</span></label>
        </div>
      `;
    }

    const defaultWidgetCss = getDefaultWidgetCss(gType, g.id ? domId : '');
    const activeWidgetCss = (cfg.custom_css && cfg.custom_css.trim()) ? cfg.custom_css : defaultWidgetCss;
    const cfgSummaryObj = {
      id: domId,
      type: gType,
      section: g.section,
      visible: parseInt(g.is_visible, 10) !== 0,
      class: `.widget.${gType}${cfg.custom_class ? ' .' + cfg.custom_class : ''}`,
      config: Object.fromEntries(Object.entries(cfg).filter(([k]) => k !== 'custom_css'))
    };
    const isDesignStart = initialTab === 'design';

    openModal({
      title: (g.id ? 'Widget Düzenle: ' : 'Yeni Widget: ') + gType,
      wide: true,
      bodyHtml: `
        <div class="tab-bar">
          <button type="button" class="tab-btn ${!isDesignStart ? 'active' : ''}" id="gTabGen">Ayarlar</button>
          <button type="button" class="tab-btn ${isDesignStart ? 'active' : ''}" id="gTabCss">Tasarım &amp; Mevcut CSS</button>
        </div>
        <div id="gPaneGen" style="display:${!isDesignStart ? 'block' : 'none'};">
          <div class="field"><label>Başlık</label><input type="text" id="gTitle" value="${esc(g.title || '')}"></div>
          <div class="field"><label class="choice-row"><input type="checkbox" id="gVisible" ${parseInt(g.is_visible, 10) !== 0 ? 'checked' : ''}><span>Bu widget'ı blogda göster</span></label></div>
          ${extraFields}
        </div>
        <div id="gPaneCss" style="display:${isDesignStart ? 'block' : 'none'};">
          <details style="margin-bottom:12px;background:#f8f9fa;border:1px solid var(--border-light);border-radius:6px;padding:8px 12px;">
            <summary style="cursor:pointer;font-size:12.5px;font-weight:500;color:var(--text);">Mevcut Widget Yapılandırması · <code>#${esc(domId)}</code> · <code>.widget.${esc(gType)}</code></summary>
            <pre style="margin:8px 0 0;font-size:11.5px;background:#1e1e1e;color:#f1f3f4;padding:10px;border-radius:6px;overflow-x:auto;">${esc(JSON.stringify(cfgSummaryObj, null, 2))}</pre>
          </details>
          <div class="color-grid" style="margin-bottom:8px;">
            <div class="field">
              <label>Arka Plan Rengi</label>
              <div class="wd-color-pair">
                <input type="color" id="gBgPick" value="${/^#[0-9a-fA-F]{6}$/.test(cfg.style_bg || '') ? cfg.style_bg : '#ffffff'}">
                <input type="text" id="gStyleBg" value="${esc(cfg.style_bg || '')}" placeholder="Tema varsayılanı">
                <button type="button" class="wd-color-clear" id="gBgClear" title="Temizle">×</button>
              </div>
            </div>
            <div class="field">
              <label>Özel CSS Sınıfı</label>
              <input type="text" id="gStyleClass" value="${esc(cfg.custom_class || '')}" placeholder="ozel-kutu">
            </div>
          </div>
          <div class="field">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;gap:8px;flex-wrap:wrap;">
              <label style="margin:0;">Widget CSS Kodları — <code>#${esc(domId)}</code> veya <code>#widget</code></label>
              <div style="display:flex;gap:6px;">
                <button type="button" class="btn-outline btn-sm" id="gResetCssBtn">Varsayılan CSS'yi Göster</button>
                <a class="btn-outline btn-sm" href="${esc((state.blogUrl || '/').replace(/\/$/, '') + '/documentation')}" target="_blank">Rehber ↗</a>
              </div>
            </div>
            <textarea id="gCustomCss" class="code-textarea" style="min-height:210px;">${esc(activeWidgetCss)}</textarea>
          </div>
        </div>
      `,
      footerHtml: `${g.id ? `<button type="button" class="btn-danger" id="gDelete" style="margin-right:auto;display:inline-flex;align-items:center;gap:5px;">${msIcon('delete', 16)} Kaldır</button>` : ''}<button class="btn-outline" id="gCancel">İptal</button><button class="btn-orange" id="gSave">Kaydet</button>`
    });
    const gDelBtn = document.getElementById('gDelete');
    const gImgFileIn = document.getElementById('gImgFile');
    if (gImgFileIn) {
      gImgFileIn.onchange = () => {
        const f = gImgFileIn.files && gImgFileIn.files[0];
        const box = document.getElementById('gImgRenameBox');
        if (!f || !box) { if (box) box.style.display = 'none'; return; }
        const parts = splitFileName(f.name);
        const nameIn = document.getElementById('gImgCustomName');
        const extEl = document.getElementById('gImgExtPill');
        const prevEl = document.getElementById('gImgFilePrev');
        if (nameIn) nameIn.value = parts.base;
        if (extEl) extEl.textContent = parts.ext || '';
        if (prevEl) prevEl.src = URL.createObjectURL(f);
        box.style.display = 'flex';
        if (nameIn) { nameIn.focus(); nameIn.select(); }
      };
    }
    if (gDelBtn) {
      gDelBtn.onclick = async () => {
        const isXml = !!parseInt((state.blog.settings_arr || {}).use_custom_template || 0, 10);
        const confirmMsg = isXml
          ? 'Bu widget hem yerleşimden hem de tema XML kodundan kalıcı olarak silinsin mi? Önceki sürüm Tema Geçmişi\'ne yedeklenir.'
          : 'Bu widget kaldırılsın mı?';
        if (!confirm(confirmMsg)) return;
        try {
          const res = await apiPost('delete_gadget', { id: g.id });
          if (res.blog) state.blog = res.blog;
          closeModal();
          toast(res.xml_synced ? 'Widget yerleşimden ve tema XML kodundan silindi.' : 'Widget kaldırıldı.');
          renderLayoutSection();
        } catch (err) { toast(err.message); }
      };
    }
    const tGen = document.getElementById('gTabGen');
    const tCss = document.getElementById('gTabCss');
    const pGen = document.getElementById('gPaneGen');
    const pCss = document.getElementById('gPaneCss');
    tGen.onclick = () => { tGen.classList.add('active'); tCss.classList.remove('active'); pGen.style.display = 'block'; pCss.style.display = 'none'; };
    tCss.onclick = () => { tCss.classList.add('active'); tGen.classList.remove('active'); pCss.style.display = 'block'; pGen.style.display = 'none'; };
    const bgPick = document.getElementById('gBgPick');
    const bgInp = document.getElementById('gStyleBg');
    if (bgPick && bgInp) {
      bgPick.oninput = () => { bgInp.value = bgPick.value; };
      bgInp.oninput = () => { if (/^#[0-9a-fA-F]{6}$/.test(bgInp.value.trim())) bgPick.value = bgInp.value.trim(); };
    }
    const bgClr = document.getElementById('gBgClear');
    if (bgClr) bgClr.onclick = () => { bgInp.value = ''; };
    document.getElementById('gResetCssBtn').onclick = () => {
      document.getElementById('gCustomCss').value = defaultWidgetCss;
    };
    const plQuickBtn = document.getElementById('gPlQuickAddBtn');
    if (plQuickBtn) {
      plQuickBtn.onclick = () => {
        const uEl = document.getElementById('gPlQuickUrl');
        const tEl = document.getElementById('gPlQuickTitle');
        const ta = document.getElementById('gPlItems');
        const u = uEl ? uEl.value.trim() : '';
        const t = tEl ? tEl.value.trim() : '';
        if (!u) { toast('Lütfen geçerli bir medya bağlantısı girin.'); if (uEl) uEl.focus(); return; }
        const line = t ? `${t} | ${u}` : u;
        if (ta) {
          ta.value = ta.value.trim() ? (ta.value.trim() + '\n' + line) : line;
        }
        if (uEl) uEl.value = '';
        if (tEl) tEl.value = '';
      };
    }

    if (gType === 'FeaturedPost') {
      const fpModeEl = document.getElementById('gFpMode');
      const fpCatWrap = document.getElementById('gFpCatWrap');
      const fpPostWrap = document.getElementById('gFpPostWrap');
      const fpCatSel = document.getElementById('gFpCat');
      const fpPostSel = document.getElementById('gFpPostSel');
      if (fpModeEl) {
        fpModeEl.onchange = () => {
          if (fpCatWrap) fpCatWrap.style.display = fpModeEl.value === 'category' ? 'block' : 'none';
          if (fpPostWrap) fpPostWrap.style.display = fpModeEl.value === 'manual' ? 'block' : 'none';
        };
      }
      apiGet('list_labels').then((res) => {
        if (!fpCatSel) return;
        const cats = Object.keys(res.labels || {});
        const curCat = String(cfg.category || '');
        fpCatSel.innerHTML = '<option value="">Kategori seçin...</option>' + cats.map((c) => `<option value="${esc(c)}" ${curCat === c ? 'selected' : ''}>${esc(c)}</option>`).join('');
      }).catch(() => { if (fpCatSel) fpCatSel.innerHTML = '<option value="">Kategori bulunamadı</option>'; });
      apiGet('list_posts', { type: 'post', status: 'published' }).then((res) => {
        if (!fpPostSel) return;
        const list = res.posts || [];
        const curPid = parseInt(cfg.post_id || 0, 10);
        fpPostSel.innerHTML = '<option value="0">Otomatik — En son yayın</option>' + list.map((p) => `<option value="${p.id}" ${curPid === parseInt(p.id, 10) ? 'selected' : ''}>${esc(p.title || 'Başlıksız')} · ${esc(p.date_formatted || '')}</option>`).join('');
      }).catch(() => { if (fpPostSel) fpPostSel.innerHTML = '<option value="0">Yayın yüklenemedi</option>'; });
    }
    if (gType === 'CategoryPosts') {
      const cpCatSel = document.getElementById('gCpCat');
      apiGet('list_labels').then((res) => {
        if (!cpCatSel) return;
        const cats = Object.keys(res.labels || {});
        const curCat = String(cfg.category || '');
        cpCatSel.innerHTML = '<option value="">Tüm Kategoriler</option>' + cats.map((c) => `<option value="${esc(c)}" ${curCat === c ? 'selected' : ''}>${esc(c)}</option>`).join('');
      }).catch(() => { if (cpCatSel) cpCatSel.innerHTML = '<option value="">Tüm Kategoriler</option>'; });
    }
    if (gType === 'ProgressBar') {
      const pbModeEl = document.getElementById('gPbMode');
      const pbCurWrap = document.getElementById('gPbCurWrap');
      if (pbModeEl && pbCurWrap) {
        pbModeEl.onchange = () => {
          pbCurWrap.style.display = pbModeEl.value === 'manual' ? 'block' : 'none';
        };
      }
    }

    document.getElementById('gCancel').onclick = closeModal;
    document.getElementById('gSave').onclick = async () => {
      const newCfg = { ...cfg };
      newCfg.style_bg = bgInp ? bgInp.value.trim() : '';
      newCfg.custom_class = document.getElementById('gStyleClass').value.trim();
      const rawCss = document.getElementById('gCustomCss').value;
      // Only persist custom_css if user actually edited it away from default template
      newCfg.custom_css = (rawCss.trim() === defaultWidgetCss.trim()) ? '' : rawCss;
      if (gType === 'HTML' || gType === 'Text' || gType === 'Attribution' || gType === 'AdSense') newCfg.content = document.getElementById('gContent').value;
      if (gType === 'Image') {
        const gImgFileEl = document.getElementById('gImgFile');
        let finalImgUrl = document.getElementById('gImgUrl').value.trim();
        if (gImgFileEl && gImgFileEl.files && gImgFileEl.files[0]) {
          toast('Resim yükleniyor...');
          const gImgNameEl = document.getElementById('gImgCustomName');
          const up = await uploadMediaWithName(gImgFileEl.files[0], gImgNameEl ? gImgNameEl.value : '');
          finalImgUrl = up.url;
        }
        newCfg.image_url = finalImgUrl;
        newCfg.link = document.getElementById('gLink').value.trim();
        newCfg.caption = document.getElementById('gCaption').value.trim();
      }
      if (gType === 'Label') {
        newCfg.display = document.getElementById('gLblDisplay').value;
        newCfg.sort = document.getElementById('gLblSort').value;
        newCfg.show_count = document.getElementById('gLblCount').checked;
      }
      if (gType === 'PopularPosts') {
        newCfg.count = parseInt(document.getElementById('gCount').value, 10) || 5;
        newCfg.period = document.getElementById('gPopPeriod').value || 'all';
        newCfg.show_rank = document.getElementById('gRank').checked;
        newCfg.show_thumbnail = document.getElementById('gThumb').checked;
        newCfg.show_snippet = document.getElementById('gSnip').checked;
        newCfg.show_views = document.getElementById('gViews').checked;
      }
      if (gType === 'RecentPosts' || gType === 'RandomPosts') {
        newCfg.count = parseInt(document.getElementById('gCount').value, 10) || 5;
        newCfg.show_thumbnail = document.getElementById('gThumb').checked;
        newCfg.show_date = document.getElementById('gDate').checked;
        newCfg.show_category = document.getElementById('gCatTag').checked;
      }
      if (gType === 'FeaturedPost') {
        newCfg.selection_mode = document.getElementById('gFpMode').value || 'latest';
        newCfg.post_id = parseInt(document.getElementById('gFpPostSel').value, 10) || 0;
        newCfg.category = document.getElementById('gFpCat').value || '';
        newCfg.badge_text = document.getElementById('gFpBadge').value.trim();
        newCfg.show_image = document.getElementById('gThumb').checked;
        newCfg.show_title = document.getElementById('gFpTitle').checked;
        newCfg.show_meta = document.getElementById('gFpMeta').checked;
        newCfg.show_snippet = document.getElementById('gSnip').checked;
      }
      if (gType === 'RecentComments') {
        newCfg.count = parseInt(document.getElementById('gCount').value, 10) || 5;
        newCfg.show_avatar = document.getElementById('gRcAv').checked;
        newCfg.show_date = document.getElementById('gRcDate').checked;
      }
      if (gType === 'BlogArchive') {
        newCfg.style = document.getElementById('gArchStyle').value || 'tree';
        newCfg.show_count = document.getElementById('gArchCount').checked;
      }
      if (gType === 'SocialLinks') {
        newCfg.display_mode = document.getElementById('gSocMode').value;
        newCfg.twitter = document.getElementById('gSocTwitter').value.trim();
        newCfg.instagram = document.getElementById('gSocInstagram').value.trim();
        newCfg.youtube = document.getElementById('gSocYoutube').value.trim();
        newCfg.github = document.getElementById('gSocGithub').value.trim();
        newCfg.linkedin = document.getElementById('gSocLinkedin').value.trim();
        newCfg.telegram = document.getElementById('gSocTelegram').value.trim();
        newCfg.tiktok = document.getElementById('gSocTiktok').value.trim();
        newCfg.whatsapp = document.getElementById('gSocWhatsapp').value.trim();
      }
      if (gType === 'ContactForm') {
        newCfg.button_text = document.getElementById('gCfBtn').value.trim() || 'Gönder';
        newCfg.recipient_email = document.getElementById('gCfRecipient').value.trim();
      }
      if (gType === 'Stats') {
        newCfg.style = document.getElementById('gStStyle').value;
        newCfg.label = document.getElementById('gStLabel').value.trim() || 'Toplam görüntüleme';
        newCfg.show_details = document.getElementById('gStDetails').checked;
      }
      if (gType === 'LinkList') {
        newCfg.links = document.getElementById('gLinks').value.split('\n').map((line) => {
          const [label, url] = line.split('|').map((x) => (x || '').trim());
          return label && url ? { label, url } : null;
        }).filter(Boolean);
      }
      if (gType === 'PageList') {
        newCfg.show_home = document.getElementById('gShowHome').checked;
        const plLines = document.getElementById('gPageLinks').value.split('\n').map((line) => {
          const [label, url] = line.split('|').map((x) => (x || '').trim());
          return label && url ? { label, url } : null;
        }).filter(Boolean);
        if (plLines.length > 0) newCfg.links = plLines;
        else delete newCfg.links;
      }
      if (gType === 'TextList') {
        newCfg.items = document.getElementById('gTextItems').value.split('\n').map((x) => x.trim()).filter(Boolean);
      }
      if (gType === 'FollowByEmail') {
        newCfg.description = document.getElementById('gFeDesc').value.trim();
        newCfg.placeholder = document.getElementById('gFePh').value.trim() || 'E-posta adresiniz...';
        newCfg.button_text = document.getElementById('gFeBtn').value.trim() || 'Abone Ol';
        newCfg.show_subscriber_count = document.getElementById('gFeSubCnt').checked;
      }
      if (gType === 'Quote') {
        newCfg.quote_text = document.getElementById('gQtText').value.trim();
        newCfg.author = document.getElementById('gQtAuthor').value.trim();
        newCfg.source_url = document.getElementById('gQtUrl').value.trim();
      }
      if (gType === 'Countdown') {
        newCfg.target_date = (document.getElementById('gCdDate').value || '').replace('T', ' ');
        newCfg.done_text = document.getElementById('gCdDone').value.trim() || 'Süre doldu!';
      }
      if (gType === 'CategoryPosts') {
        newCfg.category = document.getElementById('gCpCat').value || '';
        newCfg.count = parseInt(document.getElementById('gCount').value, 10) || 5;
        newCfg.show_thumbnail = document.getElementById('gThumb').checked;
        newCfg.show_date = document.getElementById('gDate').checked;
      }
      if (gType === 'VideoEmbed') {
        newCfg.video_url = document.getElementById('gVidUrl').value.trim();
        newCfg.caption = document.getElementById('gVidCap').value.trim();
      }
      if (gType === 'ReadingStats') {
        newCfg.show_posts = document.getElementById('gRsPosts').checked;
        newCfg.show_categories = document.getElementById('gRsCats').checked;
        newCfg.show_comments = document.getElementById('gRsComments').checked;
        newCfg.show_subscribers = document.getElementById('gRsSubs').checked;
      }
      if (gType === 'AuthorList') {
        newCfg.show_bio = document.getElementById('gAuBio').checked;
        newCfg.show_count = document.getElementById('gAuCnt').checked;
      }
      if (gType === 'AudioEmbed') {
        newCfg.audio_url = document.getElementById('gAuUrl').value.trim();
        newCfg.track_title = document.getElementById('gAuTitle').value.trim();
        newCfg.subtitle = document.getElementById('gAuSub').value.trim();
        newCfg.cover_url = document.getElementById('gAuCover').value.trim();
      }
      if (gType === 'Playlist') {
        newCfg.items = document.getElementById('gPlItems').value.split('\n').map((line) => {
          const clean = line.trim();
          if (!clean) return null;
          const parts = clean.split('|').map((x) => x.trim());
          if (parts.length === 1) {
            return { title: '', url: parts[0], artist: '' };
          }
          if (/^(https?:\/\/|\/)/i.test(parts[0])) {
            return { url: parts[0], title: parts[1] || '', artist: parts[2] || '' };
          }
          return parts[1] ? { title: parts[0], url: parts[1], artist: parts[2] || '' } : null;
        }).filter(Boolean);
        newCfg.loop_mode = document.getElementById('gPlLoop').value || 'all';
        newCfg.theme_mode = document.getElementById('gPlTheme').value || 'auto';
        newCfg.autoplay_on_load = document.getElementById('gPlAutoLoad').checked;
        newCfg.autoplay_next = document.getElementById('gPlAutoNext').checked;
        newCfg.shuffle = document.getElementById('gPlShuffle').checked;
        newCfg.show_list = document.getElementById('gPlShowList').checked;
        newCfg.compact = document.getElementById('gPlCompact').checked;
      }
      if (gType === 'Payment') {
        newCfg.mode = document.getElementById('gPayMode').value || 'fixed';
        newCfg.currency = document.getElementById('gPayCurrency').value || 'TRY';
        newCfg.item_name = document.getElementById('gPayItem').value.trim();
        newCfg.description = document.getElementById('gPayDesc').value.trim();
        newCfg.amount = Math.max(1, parseFloat(document.getElementById('gPayAmt').value) || 100);
        newCfg.button_text = document.getElementById('gPayBtn').value.trim() || 'Ödeme Yap';
        newCfg.preset_amounts = document.getElementById('gPayPresets').value.split(/[,;\s]+/).map((v) => parseFloat(v)).filter((n) => isFinite(n) && n >= 1);
        newCfg.allowed_gateways = Array.from(document.querySelectorAll('.g-pay-gw-chk:checked')).map((c) => c.value);
        newCfg.require_note = document.getElementById('gPayNote').checked;
      }
      if (gType === 'QuickLinks') {
        newCfg.links = document.getElementById('gQLinks').value.split('\n').map((line) => {
          const parts = line.split('|').map((x) => (x || '').trim());
          return parts[0] && parts[1] ? { label: parts[0], url: parts[1], desc: parts[2] || '' } : null;
        }).filter(Boolean);
      }
      if (gType === 'ProgressBar') {
        newCfg.mode = document.getElementById('gPbMode').value || 'manual';
        newCfg.label = document.getElementById('gPbLabel').value.trim() || 'Hedef';
        newCfg.current = Math.max(0, parseInt(document.getElementById('gPbCur').value, 10) || 0);
        newCfg.target = Math.max(1, parseInt(document.getElementById('gPbTarget').value, 10) || 100);
        newCfg.unit = document.getElementById('gPbUnit').value.trim();
      }
      if (gType === 'RelatedPosts') {
        newCfg.count = parseInt(document.getElementById('gCount').value, 10) || 4;
        newCfg.show_thumbnail = document.getElementById('gThumb').checked;
        newCfg.show_date = document.getElementById('gDate').checked;
      }

      try {
        const res = await apiPost('save_gadget', {
          id: g.id,
          section: g.section,
          type: gType,
          title: document.getElementById('gTitle').value,
          is_visible: document.getElementById('gVisible').checked ? 1 : 0,
          config: newCfg
        });
        if (res.blog) state.blog = res.blog;
        closeModal();
        toast(res.xml_synced ? 'Widget kaydedildi ve tema XML koduna işlendi.' : 'Widget kaydedildi.');
        renderLayoutSection();
      } catch (err) { toast(err.message); }
    };
  }

  // ==================== 6. THEME (GALLERY + CUSTOMIZER + EDIT HTML) ====================
  function renderThemeMockup(t) {
    const [p, bg, surf, txt] = t.preview_colors;
    return `
      <div class="theme-mockup" style="background:${bg};">
        <div class="tm-head" style="background:${t.defaults.header_bg};color:${t.defaults.header_text};border-bottom:1px solid rgba(128,128,128,.2);">${esc(t.name)}</div>
        <div class="tm-body">
          <div class="tm-card" style="background:${surf};border:1px solid rgba(128,128,128,.15);">
            <div class="tm-line" style="background:${p};width:70%;"></div>
            <div class="tm-line" style="background:${txt};width:95%;"></div>
            <div class="tm-line" style="background:${txt};width:85%;"></div>
            <div class="tm-line" style="background:${txt};width:60%;"></div>
          </div>
          <div class="tm-card" style="background:${surf};border:1px solid rgba(128,128,128,.15);">
            <div class="tm-line" style="background:${p};width:55%;"></div>
            <div class="tm-line" style="background:${txt};width:90%;"></div>
            <div class="tm-line" style="background:${txt};width:75%;"></div>
          </div>
        </div>
      </div>
    `;
  }

  function renderThemeSection() {
    const active = state.themes.find((t) => t.id === state.blog.theme_id) || state.themes[0];
    const s = state.blog.settings_arr || {};
    const usingXml = !!parseInt(s.use_custom_template || 0, 10);
    const previewUrl = `${adminBase()}/preview/?t=${Date.now()}`;

    ws.innerHTML = `
      <div class="section-toolbar posts-toolbar theme-toolbar">
        <div class="toolbar-left">
          <h2 style="margin:0;font-weight:500;">Tema</h2>
        </div>
        <div class="toolbar-right theme-toolbar-actions">
          <button class="btn-outline" id="openThemeHistoryBtn">${msIcon('history', 16)} Geçmiş</button>
          <button class="btn-outline" id="openDevicePreviewBtn">${msIcon('desktop', 16)} Önizleme</button>
          <button class="btn-orange" id="importBloggerThemeBtn">${msIcon('upload', 16)} İçe Aktar</button>
        </div>
      </div>

      <div class="active-theme-card">
        <div class="theme-live-frame" id="themeLiveFrame" title="Canlı Tema Önizlemesi">
          <iframe src="${esc(previewUrl)}" loading="lazy" tabindex="-1" sandbox="allow-same-origin allow-scripts"></iframe>
          <div class="theme-live-overlay">
            <button type="button" class="theme-live-btn" id="liveFramePreviewBtn">${msIcon('desktop', 14)} Büyüt</button>
            <button type="button" class="theme-live-btn" id="liveFrameRefreshBtn" title="Önizlemeyi yenile">${msIcon('sync', 14)}</button>
          </div>
        </div>
        <div class="active-theme-info">
          <div style="font-size:12px;color:var(--orange-text);font-weight:600;text-transform:uppercase;">${usingXml ? 'Aktif Özel Blogger XML Teması' : 'Etkin Dahili Tema'}</div>
          <h3 style="margin:4px 0 6px;font-size:20px;font-weight:500;">${usingXml ? esc(s.custom_template_name || 'Özel HTML / XML Şablonu') : esc(active.name)}</h3>
          <p style="color:var(--muted);margin:0 0 10px;font-size:13px;">${usingXml ? 'Blogger XML şablon motoru etkin — skin değişkenleri ve widget şablonları doğrudan çalışır.' : esc(active.description)}</p>
          <div class="theme-card-actions">
            <button class="btn-orange" id="openCustomizerBtn">${msIcon('brush', 15)} <span>Özelleştir</span></button>
            <button class="btn-outline" id="openEditHtmlBtn">${msIcon('code', 15)} <span>HTML Düzenle</span></button>
            <button class="btn-outline" id="openCommentPaletteBtn">${msIcon('comment', 15)} <span>Yorum Paleti</span></button>
            <a class="btn-outline" href="${apiUrl()}?action=${usingXml ? 'export_blogger_theme_xml' : 'export_theme'}&blog_id=${state.blogId}">${msIcon('download', 15)} <span>Yedekle</span></a>
          </div>
        </div>
      </div>

      <h3 style="margin:0 0 14px;font-weight:500;">Tema Galerisi</h3>
      <div class="theme-grid">
        ${state.themes.map((t) => `
          <div class="theme-item ${!usingXml && t.id === active.id ? 'current' : ''}">
            <div style="padding:14px;display:flex;justify-content:center;background:#fafafa;border-bottom:1px solid var(--border-light);">
              ${renderThemeMockup(t)}
            </div>
            <div class="theme-item-info">
              <div style="font-size:11.5px;color:var(--muted);">${esc(t.category)}</div>
              <h4>${esc(t.name)}</h4>
              <p>${esc(t.description)}</p>
              <div style="display:flex;gap:8px;">
                <a class="btn-outline btn-sm" href="${adminBase()}/preview/?theme_id=${esc(t.id)}" target="_blank">${msIcon('visibility', 15)} Önizle</a>
                ${!usingXml && t.id === active.id
                  ? `<span style="margin-left:auto;color:var(--green);font-weight:600;font-size:13px;display:inline-flex;align-items:center;gap:4px;">${msIcon('check', 16)} Etkin</span>`
                  : `<button class="btn-orange btn-sm" style="margin-left:auto;" data-apply-theme="${esc(t.id)}">${msIcon('check', 15)} Uygula</button>`}
              </div>
            </div>
          </div>
        `).join('')}
      </div>
    `;

    ws.querySelectorAll('[data-apply-theme]').forEach((btn) => {
      btn.onclick = async () => {
        try {
          const res = await apiPost('apply_theme', { theme_id: btn.dataset.applyTheme, reset_defaults: 1 });
          state.blog = res.blog;
          toast('Yeni tema uygulandı! Önceki tema geçmişe yedeklendi.');
          renderThemeSection();
        } catch (err) { toast(err.message); }
      };
    });

    document.getElementById('importBloggerThemeBtn').onclick = () => openThemeImportModal();
    document.getElementById('openThemeHistoryBtn').onclick = () => openThemeHistoryModal();
    document.getElementById('openDevicePreviewBtn').onclick = () => openDevicePreviewModal();
    document.getElementById('liveFramePreviewBtn').onclick = () => openDevicePreviewModal();
    document.getElementById('liveFrameRefreshBtn').onclick = () => {
      const fr = ws.querySelector('.theme-live-frame iframe');
      if (fr) fr.src = `${adminBase()}/preview/?t=${Date.now()}`;
    };
    document.getElementById('openCommentPaletteBtn').onclick = () => openCommentPaletteModal();
    document.getElementById('openCustomizerBtn').onclick = () => openThemeCustomizerModal(active);
    document.getElementById('openEditHtmlBtn').onclick = () => renderEditHtmlView();

    // Keep live preview iframe perfectly scaled to its responsive container width
    const liveFrameWrap = document.getElementById('themeLiveFrame');
    if (liveFrameWrap) {
      const liveIfr = liveFrameWrap.querySelector('iframe');
      const syncPreviewScale = () => {
        if (!liveIfr || !liveFrameWrap.clientWidth) return;
        const sc = liveFrameWrap.clientWidth / 1200;
        liveIfr.style.transform = `scale(${sc})`;
        liveIfr.style.height = Math.ceil(liveFrameWrap.clientHeight / Math.max(sc, 0.05)) + 'px';
      };
      syncPreviewScale();
      if (typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(syncPreviewScale);
        ro.observe(liveFrameWrap);
      }
    }
  }

  // ---- Comment Form Color Palette Modal (Theme Page) ----
  function openCommentPaletteModal() {
    const s = state.blog.settings_arr || {};
    const cur = (s.comment_palette && typeof s.comment_palette === 'object') ? s.comment_palette : {};
    const defaults = {
      accent: '#ff5722',
      surface: '#f1f3f4',
      text: '#202124',
      muted: '#5f6368',
      font_family: 'roboto',
      font_size: 14,
      radius: 6,
      placeholder: 'Düşüncelerinizi paylaşın...',
      submit_label: 'Yayınla',
      show_toolbar: 1,
      show_counter: 1
    };
    const pal = { ...defaults, ...cur };
    const fontStacks = {
      roboto: "Roboto, -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif",
      inter: "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
      georgia: "Georgia, 'Times New Roman', serif",
      segoe: "'Segoe UI', Helvetica, Arial, sans-serif",
      mono: "'Roboto Mono', Consolas, monospace"
    };
    const presets = [
      { name: 'Varsayılan · Blogger', accent: '#ff5722', surface: '#f1f3f4', text: '#202124', muted: '#5f6368' },
      { name: 'Koyu Mod', accent: '#ff7043', surface: '#25272d', text: '#f1f3f4', muted: '#9aa0a6' },
      { name: 'Minimal Gri', accent: '#202124', surface: '#f1f3f4', text: '#202124', muted: '#5f6368' },
      { name: 'Mavi', accent: '#1a73e8', surface: '#f1f3f4', text: '#202124', muted: '#5f6368' }
    ];
    const normHex = (v) => {
      let x = String(v || '').trim();
      if (x && !x.startsWith('#')) x = '#' + x;
      if (/^#[0-9a-fA-F]{3}$/.test(x)) x = '#' + x[1] + x[1] + x[2] + x[2] + x[3] + x[3];
      return /^#[0-9a-fA-F]{6}$/.test(x) ? x.toLowerCase() : '';
    };
    const row = (k, label) => `
      <div class="color-row">
        <label>${label}</label>
        <div class="hex-color-wrap">
          <input type="color" id="cp_${k}" value="${esc(normHex(pal[k]) || defaults[k])}">
          <input type="text" id="cp_${k}Hex" value="${esc(normHex(pal[k]) || defaults[k])}" maxlength="7" aria-label="${label} HEX">
        </div>
      </div>`;

    openModal({
      title: 'Yorum Görünümü ve Form Ayarları',
      wide: true,
      bodyHtml: `
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px;">
          ${presets.map((pr, idx) => `<button type="button" class="btn-outline btn-sm" data-cp-preset="${idx}"><span style="display:inline-block;width:10px;height:10px;border-radius:3px;background:${pr.accent};"></span> ${esc(pr.name)}</button>`).join('')}
        </div>
        <div class="color-grid" style="margin-bottom:14px;">
          ${row('accent', 'Vurgu & Gönder Butonu')}
          ${row('surface', 'Yazı Alanı Arka Planı')}
          ${row('text', 'Ana Metin Rengi')}
          ${row('muted', 'İkincil Metin & İkonlar')}
        </div>
        <div class="color-grid" style="margin-bottom:14px;">
          <div class="field" style="margin-bottom:0;">
            <label for="cpFontFamily">Yorum Yazı Tipi</label>
            <select id="cpFontFamily">
              <option value="roboto" ${pal.font_family === 'roboto' ? 'selected' : ''}>Roboto — Varsayılan</option>
              <option value="inter" ${pal.font_family === 'inter' ? 'selected' : ''}>Inter / Sistem</option>
              <option value="georgia" ${pal.font_family === 'georgia' ? 'selected' : ''}>Georgia — Serif</option>
              <option value="segoe" ${pal.font_family === 'segoe' ? 'selected' : ''}>Segoe UI / Helvetica</option>
              <option value="mono" ${pal.font_family === 'mono' ? 'selected' : ''}>Roboto Mono — Kod</option>
            </select>
          </div>
          <div class="field" style="margin-bottom:0;">
            <label for="cpFontSize">Yazı Boyutu ve Köşe</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
              <select id="cpFontSize" aria-label="Yazı boyutu">
                <option value="13" ${parseInt(pal.font_size, 10) === 13 ? 'selected' : ''}>13px Küçük</option>
                <option value="14" ${parseInt(pal.font_size, 10) === 14 ? 'selected' : ''}>14px Normal</option>
                <option value="15" ${parseInt(pal.font_size, 10) === 15 ? 'selected' : ''}>15px Rahat</option>
                <option value="16" ${parseInt(pal.font_size, 10) === 16 ? 'selected' : ''}>16px Büyük</option>
              </select>
              <select id="cpRadius" aria-label="Köşe yuvarlatma">
                <option value="4" ${parseInt(pal.radius, 10) === 4 ? 'selected' : ''}>4px Keskin</option>
                <option value="6" ${parseInt(pal.radius, 10) === 6 ? 'selected' : ''}>6px Normal</option>
                <option value="10" ${parseInt(pal.radius, 10) === 10 ? 'selected' : ''}>10px Yumuşak</option>
                <option value="14" ${parseInt(pal.radius, 10) === 14 ? 'selected' : ''}>14px Yuvarlak</option>
              </select>
            </div>
          </div>
        </div>
        <div class="color-grid" style="margin-bottom:12px;">
          <div class="field" style="margin-bottom:0;">
            <label for="cpPlaceholder">Yorum Kutusu Yer Tutucusu</label>
            <input type="text" id="cpPlaceholder" value="${esc(pal.placeholder || defaults.placeholder)}" maxlength="120">
          </div>
          <div class="field" style="margin-bottom:0;">
            <label for="cpSubmitLabel">Gönder Butonu Yazısı</label>
            <input type="text" id="cpSubmitLabel" value="${esc(pal.submit_label || defaults.submit_label)}" maxlength="32">
          </div>
        </div>
        <div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:14px;">
          <label class="check-inline" style="font-size:13px;"><input type="checkbox" id="cpShowToolbar" ${parseInt(pal.show_toolbar, 10) !== 0 ? 'checked' : ''}> <span>Biçimlendirme araç çubuğunu göster</span></label>
          <label class="check-inline" style="font-size:13px;"><input type="checkbox" id="cpShowCounter" ${parseInt(pal.show_counter, 10) !== 0 ? 'checked' : ''}> <span>Karakter sayacını göster</span></label>
        </div>
        <div style="font-size:12px;color:var(--muted);margin-bottom:6px;">Canlı Önizleme</div>
        <div id="cpPreview" style="padding:14px;border-radius:8px;border:1px solid var(--border-light);">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;">
            <div style="display:flex;align-items:center;gap:8px;">
              <span id="cpPrevAv" style="width:32px;height:32px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-weight:600;font-size:13px;">Y</span>
              <span id="cpPrevSel" style="font-weight:500;">Ad Soyad ve E-posta ▾</span>
            </div>
            <span id="cpPrevCnt" style="font-size:11.5px;">0 / 4000</span>
          </div>
          <div id="cpPrevTa" style="padding:11px 13px;min-height:52px;margin-bottom:8px;">${esc(pal.placeholder || defaults.placeholder)}</div>
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <span id="cpPrevTools" style="font-size:12.5px;display:inline-flex;gap:10px;"><span>😀</span><b>B</b><i>I</i><span>&lt;/&gt;</span><span>🔗</span></span>
            <span id="cpPrevBtn" style="padding:7px 15px;color:#fff;font-size:13px;font-weight:600;margin-left:auto;">${esc(pal.submit_label || defaults.submit_label)}</span>
          </div>
        </div>
      `,
      footerHtml: `<button type="button" class="btn-outline" id="cpReset" style="margin-right:auto;">Varsayılana Sıfırla</button><button type="button" class="btn-outline" id="cpCancel">İptal</button><button type="button" class="btn-orange" id="cpSave">Kaydet</button>`
    });

    const keys = ['accent', 'surface', 'text', 'muted'];
    const readPal = () => {
      const out = {};
      keys.forEach((k) => { out[k] = normHex(document.getElementById('cp_' + k + 'Hex').value) || defaults[k]; });
      out.font_family = document.getElementById('cpFontFamily').value || 'roboto';
      out.font_size = parseInt(document.getElementById('cpFontSize').value, 10) || 14;
      out.radius = parseInt(document.getElementById('cpRadius').value, 10) || 6;
      out.placeholder = document.getElementById('cpPlaceholder').value.trim() || defaults.placeholder;
      out.submit_label = document.getElementById('cpSubmitLabel').value.trim() || defaults.submit_label;
      out.show_toolbar = document.getElementById('cpShowToolbar').checked ? 1 : 0;
      out.show_counter = document.getElementById('cpShowCounter').checked ? 1 : 0;
      return out;
    };
    const paintPreview = () => {
      const p = readPal();
      const box = document.getElementById('cpPreview');
      box.style.fontFamily = fontStacks[p.font_family] || fontStacks.roboto;
      box.style.fontSize = p.font_size + 'px';
      box.style.background = (parseInt(p.surface.slice(1, 3), 16) < 70) ? '#141519' : '#ffffff';
      document.getElementById('cpPrevAv').style.background = p.accent;
      const sel = document.getElementById('cpPrevSel');
      sel.style.color = p.text;
      const cnt = document.getElementById('cpPrevCnt');
      cnt.style.color = p.muted;
      cnt.style.display = p.show_counter ? '' : 'none';
      const ta = document.getElementById('cpPrevTa');
      ta.style.background = p.surface;
      ta.style.color = p.muted;
      ta.style.borderRadius = p.radius + 'px';
      ta.textContent = p.placeholder;
      const tools = document.getElementById('cpPrevTools');
      tools.style.color = p.muted;
      tools.style.display = p.show_toolbar ? 'inline-flex' : 'none';
      const btn = document.getElementById('cpPrevBtn');
      btn.style.background = p.accent;
      btn.style.borderRadius = p.radius + 'px';
      btn.textContent = p.submit_label;
    };
    const setPal = (obj, resetAll = false) => {
      keys.forEach((k) => {
        const v = normHex(obj[k]) || defaults[k];
        document.getElementById('cp_' + k).value = v;
        document.getElementById('cp_' + k + 'Hex').value = v;
      });
      if (resetAll) {
        document.getElementById('cpFontFamily').value = defaults.font_family;
        document.getElementById('cpFontSize').value = String(defaults.font_size);
        document.getElementById('cpRadius').value = String(defaults.radius);
        document.getElementById('cpPlaceholder').value = defaults.placeholder;
        document.getElementById('cpSubmitLabel').value = defaults.submit_label;
        document.getElementById('cpShowToolbar').checked = true;
        document.getElementById('cpShowCounter').checked = true;
      }
      paintPreview();
    };
    keys.forEach((k) => {
      const pick = document.getElementById('cp_' + k);
      const hex = document.getElementById('cp_' + k + 'Hex');
      pick.oninput = () => { hex.value = pick.value.toLowerCase(); paintPreview(); };
      hex.oninput = () => { const h = normHex(hex.value); if (h) { pick.value = h; paintPreview(); } };
    });
    ['cpFontFamily', 'cpFontSize', 'cpRadius', 'cpPlaceholder', 'cpSubmitLabel', 'cpShowToolbar', 'cpShowCounter'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) { el.oninput = paintPreview; el.onchange = paintPreview; }
    });
    modalBody.querySelectorAll('[data-cp-preset]').forEach((b) => {
      b.onclick = () => setPal(presets[parseInt(b.dataset.cpPreset, 10)] || defaults, false);
    });
    paintPreview();

    document.getElementById('cpReset').onclick = () => setPal(defaults, true);
    document.getElementById('cpCancel').onclick = closeModal;
    document.getElementById('cpSave').onclick = async () => {
      try {
        const res = await apiPost('save_comment_palette', { comment_palette: readPal() });
        state.blog = res.blog;
        closeModal();
        toast('Yorum görünümü ve form ayarları kaydedildi!');
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  // ---- Responsive Multi-Device Live Preview Modal ----
  function openDevicePreviewModal() {
    let curDevice = 'desktop';
    const basePrev = `${adminBase()}/preview/`;
    openModal({
      title: 'Canlı Cihaz Önizleme',
      wide: true,
      bodyHtml: `
        <div class="dev-preview-bar">
          <div style="display:flex;gap:6px;">
            <button type="button" class="btn-orange btn-sm" data-dev="desktop">${msIcon('desktop', 15)} Masaüstü</button>
            <button type="button" class="btn-outline btn-sm" data-dev="tablet">${msIcon('tablet', 15)} Tablet</button>
            <button type="button" class="btn-outline btn-sm" data-dev="mobile">${msIcon('mobile', 15)} Mobil</button>
          </div>
          <div style="display:flex;gap:6px;">
            <button type="button" class="btn-outline btn-sm" id="devPrevReload">${msIcon('sync', 15)} Yenile</button>
            <a class="btn-outline btn-sm" href="${esc(basePrev)}" target="_blank">${msIcon('open_in_new', 15)} Yeni Sekme</a>
          </div>
        </div>
        <div class="dev-preview-stage">
          <iframe id="devPrevIframe" class="dev-preview-frame desktop" src="${esc(basePrev + '?t=' + Date.now())}"></iframe>
        </div>
      `,
      footerHtml: `<button type="button" class="btn-outline" id="devPrevClose">Kapat</button>`
    });
    const frame = document.getElementById('devPrevIframe');
    modalBody.querySelectorAll('[data-dev]').forEach((b) => {
      b.onclick = () => {
        curDevice = b.dataset.dev;
        frame.className = 'dev-preview-frame ' + curDevice;
        modalBody.querySelectorAll('[data-dev]').forEach((x) => {
          x.className = (x === b ? 'btn-orange' : 'btn-outline') + ' btn-sm';
        });
      };
    });
    document.getElementById('devPrevReload').onclick = () => { frame.src = `${basePrev}?t=${Date.now()}`; };
    document.getElementById('devPrevClose').onclick = closeModal;
  }

  // ---- Smart Theme Importer Modal (Drag & Drop + Multi-Theme ZIP Picker + Direct XML Paste) ----
  function openThemeImportModal() {
    let selectedFile = null;
    let selectedZipEntry = '';

    openModal({
      title: 'Blogger Teması İçe Aktar',
      wide: true,
      bodyHtml: `
        <div class="tab-bar">
          <button type="button" class="tab-btn active" id="tiTabFile">${msIcon('upload', 15)} Dosya / ZIP Yükle</button>
          <button type="button" class="tab-btn" id="tiTabPaste">${msIcon('code', 15)} XML / HTML Yapıştır</button>
        </div>
        <div id="tiPaneFile">
          <div class="theme-dropzone" id="tiDropzone">
            <div style="color:var(--orange-text);margin-bottom:6px;">${msIcon('upload', 28)}</div>
            <div style="font-weight:500;margin-bottom:4px;">Blogger .xml, .zip, .html veya .json dosyasını sürükleyin</div>
            <small style="color:var(--muted);">veya tıklayarak cihazınızdan seçin · Çoklu tema içeren .zip paketleri desteklenir</small>
            <input type="file" id="tiFileInput" accept=".xml,.html,.htm,.json,.zip" style="display:none">
          </div>
          <div id="tiFileStatus" style="margin-top:12px;"></div>
        </div>
        <div id="tiPanePaste" style="display:none;">
          <div class="field">
            <label>Tema Adı — İsteğe bağlı</label>
            <input type="text" id="tiPasteName" placeholder="Örn: Pacific Özel Tema">
          </div>
          <div class="field">
            <label>Blogger XML / HTML Şablon Kodu</label>
            <textarea id="tiPasteCode" class="code-textarea" style="min-height:220px;" placeholder="<?xml version=&quot;1.0&quot; encoding=&quot;UTF-8&quot; ?>..."></textarea>
          </div>
        </div>
        <div id="tiResultArea" style="display:none;"></div>
      `,
      footerHtml: `<button type="button" class="btn-outline" id="tiCancel">Kapat</button><button type="button" class="btn-orange" id="tiSubmit" style="display:none;">${msIcon('upload', 16)} Temayı Yükle</button>`
    });

    const tabFile = document.getElementById('tiTabFile');
    const tabPaste = document.getElementById('tiTabPaste');
    const paneFile = document.getElementById('tiPaneFile');
    const panePaste = document.getElementById('tiPanePaste');
    const dropzone = document.getElementById('tiDropzone');
    const fileInput = document.getElementById('tiFileInput');
    const statusBox = document.getElementById('tiFileStatus');
    const resultArea = document.getElementById('tiResultArea');
    const submitBtn = document.getElementById('tiSubmit');
    let activeTab = 'file';

    tabFile.onclick = () => {
      activeTab = 'file';
      tabFile.classList.add('active'); tabPaste.classList.remove('active');
      paneFile.style.display = 'block'; panePaste.style.display = 'none';
      submitBtn.style.display = selectedFile ? 'inline-flex' : 'none';
    };
    tabPaste.onclick = () => {
      activeTab = 'paste';
      tabPaste.classList.add('active'); tabFile.classList.remove('active');
      panePaste.style.display = 'block'; paneFile.style.display = 'none';
      submitBtn.style.display = 'inline-flex';
    };

    const showImportSuccess = (res) => {
      state.blog = res.blog;
      paneFile.style.display = 'none';
      panePaste.style.display = 'none';
      submitBtn.style.display = 'none';
      resultArea.style.display = 'block';
      if (res.mode === 'xml') {
        const warns = Array.isArray(res.xml_warnings) ? res.xml_warnings : [];
        resultArea.innerHTML = `
          <div style="background:#e6f4ea;border:1px solid #ceead6;color:#137333;padding:12px 14px;border-radius:8px;margin-bottom:14px;">
            <strong>${esc(res.theme_name || 'Tema')} başarıyla içe aktarıldı!</strong>
            ${res.source_file ? `<div style="font-size:12px;margin-top:2px;">Kaynak: <code>${esc(res.source_file)}</code></div>` : ''}
          </div>
          <div class="theme-meta-pills" style="margin-bottom:14px;">
            <span class="theme-pill accent">Blogger v${esc(res.layout_version || 2)}</span>
            <span class="theme-pill">${esc(res.section_count || 0)} bölüm</span>
            <span class="theme-pill">${esc(res.imported_widgets || 0)} widget senkronize</span>
            <span class="theme-pill">${esc(res.extracted_vars || 0)} değişken · ${esc(res.var_group_count || 0)} grup</span>
            ${res.css_var_count ? `<span class="theme-pill">${esc(res.css_var_count)} CSS :root</span>` : ''}
            <span class="theme-pill">${esc(res.script_count || 0)} JS</span>
          </div>
          ${warns.length ? `<div style="background:#fef7e0;border:1px solid #fde293;color:#8a5300;padding:10px 12px;border-radius:8px;font-size:12.5px;margin-bottom:12px;"><strong>XML Uyarıları:</strong><br>${warns.map((w) => '• ' + esc(w)).join('<br>')}</div>` : ''}
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn-orange" id="tiGoPreview">${msIcon('desktop', 16)} Cihaz Önizleme</button>
            <button type="button" class="btn-outline" id="tiGoCustom">${msIcon('brush', 16)} Özelleştir</button>
            <button type="button" class="btn-outline" id="tiGoLayout">${msIcon('widgets', 16)} Yerleşime Git</button>
          </div>
        `;
        document.getElementById('tiGoPreview').onclick = () => { renderThemeSection(); openDevicePreviewModal(); };
        document.getElementById('tiGoCustom').onclick = () => { renderThemeSection(); openThemeCustomizerModal(); };
        document.getElementById('tiGoLayout').onclick = () => { closeModal(); navigate('layout', true); };
      } else {
        resultArea.innerHTML = `<div style="background:#e6f4ea;border:1px solid #ceead6;color:#137333;padding:12px 14px;border-radius:8px;">Tema yedeği başarıyla geri yüklendi!</div>`;
      }
      renderThemeSection();
    };

    const runImport = async () => {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Yükleniyor...';
      try {
        let res;
        if (activeTab === 'paste') {
          const code = document.getElementById('tiPasteCode').value;
          if (!code.trim()) throw new Error('Lütfen tema XML / HTML kodunu yapıştırın.');
          res = await apiPost('import_blogger_theme_xml', {
            raw_xml: code,
            theme_name: document.getElementById('tiPasteName').value.trim()
          });
        } else {
          if (!selectedFile) throw new Error('Lütfen bir tema dosyası seçin.');
          const fd = new FormData();
          fd.append('file', selectedFile);
          if (selectedZipEntry) fd.append('zip_entry', selectedZipEntry);
          res = await apiPost('import_blogger_theme_xml', fd, true);
        }
        showImportSuccess(res);
      } catch (err) {
        statusBox.innerHTML = `<div style="background:#fce8e6;color:#c5221f;padding:10px 12px;border-radius:8px;font-size:13px;">${esc(err.message)}</div>`;
        toast(err.message);
      } finally {
        submitBtn.disabled = false;
        submitBtn.innerHTML = `${msIcon('upload', 16)} Temayı Yükle`;
      }
    };

    const handleFilePicked = async (file) => {
      if (!file) return;
      selectedFile = file;
      selectedZipEntry = '';
      const kb = Math.max(1, Math.round(file.size / 1024));
      if (/\.zip$/i.test(file.name)) {
        statusBox.innerHTML = `<div style="font-size:13px;color:var(--muted);">ZIP paketi taranıyor: <strong>${esc(file.name)}</strong> · ${kb} KB...</div>`;
        submitBtn.style.display = 'none';
        try {
          const fd = new FormData();
          fd.append('file', file);
          const scan = await apiPost('inspect_theme_zip', fd, true);
          const list = scan.candidates || [];
          if (list.length === 0) {
            statusBox.innerHTML = `<div style="background:#fce8e6;color:#c5221f;padding:10px 12px;border-radius:8px;font-size:13px;">Bu ZIP içinde geçerli Blogger XML teması bulunamadı.</div>`;
            return;
          }
          selectedZipEntry = list[0].entry;
          if (list.length === 1) {
            const c = list[0];
            statusBox.innerHTML = `
              <div style="background:#f8f9fa;border:1px solid var(--border);border-radius:8px;padding:10px 12px;font-size:13px;">
                <strong>${esc(c.theme_name)}</strong> <span style="color:var(--muted);">· ${esc(c.filename)} · v${c.layout_version} · ${c.section_count} bölüm · ${c.widget_count} widget · ${c.var_count} değişken</span>
              </div>`;
          } else {
            statusBox.innerHTML = `
              <div style="font-size:13px;font-weight:500;margin-bottom:6px;">ZIP içinde ${list.length} tema bulundu — yüklemek istediğinizi seçin:</div>
              <div class="zip-theme-list">
                ${list.map((c, idx) => `
                  <label class="zip-theme-opt">
                    <input type="radio" name="zipThemePick" value="${esc(c.entry)}" ${idx === 0 ? 'checked' : ''}>
                    <div style="flex:1;min-width:0;">
                      <strong>${esc(c.theme_name)}</strong>
                      <div style="font-size:12px;color:var(--muted);">${esc(c.filename)} · v${c.layout_version} · ${c.section_count} bölüm · ${c.widget_count} widget · ${Math.max(1, Math.round(c.byte_size / 1024))} KB</div>
                    </div>
                  </label>
                `).join('')}
              </div>`;
            statusBox.querySelectorAll('input[name="zipThemePick"]').forEach((r) => {
              r.onchange = () => { selectedZipEntry = r.value; };
            });
          }
          submitBtn.style.display = 'inline-flex';
        } catch (err) {
          statusBox.innerHTML = `<div style="background:#fce8e6;color:#c5221f;padding:10px 12px;border-radius:8px;font-size:13px;">${esc(err.message)}</div>`;
        }
      } else {
        statusBox.innerHTML = `<div style="background:#f8f9fa;border:1px solid var(--border);border-radius:8px;padding:10px 12px;font-size:13px;">Seçili dosya: <strong>${esc(file.name)}</strong> · ${kb} KB</div>`;
        submitBtn.style.display = 'inline-flex';
      }
    };

    dropzone.onclick = () => fileInput.click();
    fileInput.onchange = () => handleFilePicked(fileInput.files[0]);
    dropzone.ondragover = (e) => { e.preventDefault(); dropzone.classList.add('dragover'); };
    dropzone.ondragleave = () => dropzone.classList.remove('dragover');
    dropzone.ondrop = (e) => {
      e.preventDefault();
      dropzone.classList.remove('dragover');
      if (e.dataTransfer.files && e.dataTransfer.files[0]) handleFilePicked(e.dataTransfer.files[0]);
    };

    submitBtn.onclick = runImport;
    document.getElementById('tiCancel').onclick = closeModal;
  }

  // ---- Automatic Theme Revision History Modal ----
  async function openThemeHistoryModal() {
    openModal({
      title: 'Tema Sürüm Geçmişi',
      wide: true,
      bodyHtml: '<div class="loading-state">Geçmiş yükleniyor...</div>',
      footerHtml: `<button type="button" class="btn-outline" id="thClose">Kapat</button>`
    });
    document.getElementById('thClose').onclick = closeModal;
    try {
      const data = await apiGet('list_theme_history');
      const items = data.history || [];
      if (items.length === 0) {
        modalBody.innerHTML = '<p style="color:var(--muted);text-align:center;padding:28px;">Henüz otomatik tema yedeği yok. Tema içe aktardığınızda, HTML düzenlediğinizde veya değiştirdiğinizde önceki sürüm otomatik olarak buraya kaydedilir.</p>';
        return;
      }
      modalBody.innerHTML = items.map((h) => `
        <div class="snap-row">
          <div style="flex:1;min-width:200px;">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <strong>${esc(h.theme_name)}</strong>
              <span class="theme-pill ${h.mode === 'xml' ? 'accent' : ''}">${h.mode === 'xml' ? 'XML' : 'Dahili'}</span>
              <span class="theme-pill">${esc(h.reason)}</span>
            </div>
            <div style="font-size:12px;color:var(--muted);margin-top:3px;">
              ${esc(h.created_at)}${h.byte_size ? ` · ${Math.max(1, Math.round(h.byte_size / 1024))} KB` : ''}${h.section_count ? ` · ${h.section_count} bölüm` : ''}
            </div>
          </div>
          <div style="display:flex;gap:6px;">
            <button type="button" class="btn-orange btn-sm" data-snap-restore="${esc(h.id)}">${msIcon('undo', 15)} Geri Yükle</button>
            <button type="button" class="icon-btn sm danger" data-snap-del="${esc(h.id)}" title="Sil">${msIcon('delete', 17)}</button>
          </div>
        </div>
      `).join('');

      modalBody.querySelectorAll('[data-snap-restore]').forEach((b) => {
        b.onclick = async () => {
          if (!confirm('Bu tema sürümü geri yüklensin mi? Mevcut temanız da otomatik yedeklenecektir.')) return;
          try {
            const res = await apiPost('restore_theme_snapshot', { snapshot_id: b.dataset.snapRestore });
            state.blog = res.blog;
            closeModal();
            toast('Tema sürümü geri yüklendi!');
            renderThemeSection();
          } catch (err) { toast(err.message); }
        };
      });
      modalBody.querySelectorAll('[data-snap-del]').forEach((b) => {
        b.onclick = async () => {
          await apiPost('delete_theme_snapshot', { snapshot_id: b.dataset.snapDel });
          toast('Yedek silindi.');
          openThemeHistoryModal();
        };
      });
    } catch (err) {
      modalBody.innerHTML = `<div style="color:var(--red);">${esc(err.message)}</div>`;
    }
  }

  // ---- Dynamic Blogger Theme Designer (Supports Real XML <Group>/<Variable> AND Built-in Themes!) ----
  async function openThemeCustomizerModal(activeFallback) {
    const active = activeFallback || state.themes.find((t) => t.id === state.blog.theme_id) || state.themes[0];
    openModal({
      title: 'Tema Tasarımcısı',
      wide: true,
      bodyHtml: '<div class="loading-state">Tema değişkenleri yükleniyor...</div>',
      footerHtml: `<button type="button" class="btn-outline" id="tcCancel">İptal</button>`
    });
    document.getElementById('tcCancel').onclick = closeModal;

    const normHex = (v) => {
      let s = String(v || '').trim();
      if (s && !s.startsWith('#')) s = '#' + s;
      if (/^#[0-9a-fA-F]{3}$/.test(s)) s = '#' + s[1] + s[1] + s[2] + s[2] + s[3] + s[3];
      return /^#[0-9a-fA-F]{6}$/.test(s) ? s.toLowerCase() : '';
    };

    try {
      const vd = await apiGet('get_theme_variables');
      const groups = vd.groups || [];
      const cssVars = vd.css_vars || [];
      const isXmlDesigner = !!(vd.use_custom_template && (groups.length > 0 || cssVars.length > 0));
      modalTitle.textContent = 'Tema Tasarımcısı — ' + (vd.theme_name || active.name);

      if (isXmlDesigner) {
        let totalVars = 0;
        groups.forEach((g) => { totalVars += (g.variables || []).length; });
        const defaultTab = groups.length > 0 ? 'vars' : 'root';

        const renderVarRow = (v, idx) => {
          const id = 'vdVar_' + idx;
          let ctrl = '';
          if (v.type === 'color') {
            const hex = normHex(v.value) || '#ffffff';
            ctrl = `
              <input type="color" id="${id}_pick" value="${esc(hex)}" data-vd-pick="${id}">
              <input type="text" id="${id}" data-vd-name="${esc(v.name)}" data-vd-def="${esc(v.default)}" value="${esc(v.value)}" maxlength="30">`;
          } else if (v.type === 'length') {
            const numVal = parseInt(v.value, 10) || 0;
            const minN = parseInt(v.min, 10) || 0;
            const maxN = parseInt(v.max, 10) || Math.max(400, numVal * 2);
            const unit = (String(v.value).match(/[a-z%]+$/i) || ['px'])[0];
            ctrl = `
              <input type="range" id="${id}_rng" min="${minN}" max="${maxN}" value="${numVal}" data-vd-rng="${id}" data-vd-unit="${esc(unit)}">
              <input type="text" id="${id}" data-vd-name="${esc(v.name)}" data-vd-def="${esc(v.default)}" value="${esc(v.value)}" style="max-width:90px;">`;
          } else if (v.type === 'background') {
            const mHex = (v.value.match(/#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b/) || [])[0] || '#ffffff';
            ctrl = `
              <input type="color" id="${id}_bgpick" value="${esc(normHex(mHex) || '#ffffff')}" data-vd-bgpick="${id}" title="Arka plan rengini değiştir">
              <input type="text" id="${id}" data-vd-name="${esc(v.name)}" data-vd-def="${esc(v.default)}" value="${esc(v.value)}">`;
          } else {
            ctrl = `<input type="text" id="${id}" data-vd-name="${esc(v.name)}" data-vd-def="${esc(v.default)}" value="${esc(v.value)}">`;
          }
          return `
            <div class="vd-var-row" data-vd-search="${esc((v.description + ' ' + v.name).toLowerCase())}">
              <div class="vd-var-info">
                <strong>${esc(v.description)}</strong>
                <code>${esc(v.name)}</code>
              </div>
              <div class="vd-var-ctrl">
                ${ctrl}
                <button type="button" class="icon-btn sm" data-vd-reset="${id}" title="Varsayılana dön: ${esc(v.default)}">${msIcon('undo', 16)}</button>
              </div>
            </div>`;
        };

        const renderCssRootRow = (cv, idx) => {
          const id = 'vdCss_' + idx;
          const hex = cv.type === 'color' ? normHex(cv.value) : '';
          const ctrl = hex
            ? `<input type="color" id="${id}_pick" value="${esc(hex)}" data-vd-pick="${id}"><input type="text" id="${id}" data-vd-css="${esc(cv.name)}" data-vd-def="${esc(cv.value)}" value="${esc(cv.value)}" maxlength="40">`
            : `<input type="text" id="${id}" data-vd-css="${esc(cv.name)}" data-vd-def="${esc(cv.value)}" value="${esc(cv.value)}">`;
          return `
            <div class="vd-var-row" data-vd-search="${esc((cv.label + ' ' + cv.name).toLowerCase())}">
              <div class="vd-var-info">
                <strong>${esc(cv.label)}</strong>
                <code>${esc(cv.name)}</code>
              </div>
              <div class="vd-var-ctrl">
                ${ctrl}
                <button type="button" class="icon-btn sm" data-vd-reset="${id}" title="Mevcut değere dön: ${esc(cv.value)}">${msIcon('undo', 16)}</button>
              </div>
            </div>`;
        };

        let varSeq = 0;
        const groupsHtml = groups.map((g, gi) => `
          <details class="vd-group" ${gi < 2 ? 'open' : ''}>
            <summary>
              <span>${esc(g.title)}</span>
              <span class="theme-pill">${(g.variables || []).length} ayar</span>
            </summary>
            <div class="vd-group-body">
              ${(g.variables || []).map((v) => renderVarRow(v, varSeq++)).join('')}
            </div>
          </details>
        `).join('');

        const rootColors = cssVars.filter((c) => c.type === 'color');
        const rootOthers = cssVars.filter((c) => c.type !== 'color');
        let cssSeq = 0;
        const cssRootHtml = `
          ${rootColors.length ? `
          <details class="vd-group" open>
            <summary><span>Renk Değişkenleri · Açık / Koyu Mod</span><span class="theme-pill">${rootColors.length} renk</span></summary>
            <div class="vd-group-body">${rootColors.map((c) => renderCssRootRow(c, cssSeq++)).join('')}</div>
          </details>` : ''}
          ${rootOthers.length ? `
          <details class="vd-group" ${rootColors.length === 0 ? 'open' : ''}>
            <summary><span>Yazı Tipi, Boyut & Diğer :root Ayarları</span><span class="theme-pill">${rootOthers.length} ayar</span></summary>
            <div class="vd-group-body">${rootOthers.map((c) => renderCssRootRow(c, cssSeq++)).join('')}</div>
          </details>` : ''}
        `;

        const hasSavedCustomCss = !!String(vd.custom_css || '').trim();
        modalBody.innerHTML = `
          <div class="tab-bar">
            ${groups.length ? `<button type="button" class="tab-btn ${defaultTab === 'vars' ? 'active' : ''}" id="vdTabVars">${msIcon('palette', 15)} Tema Değişkenleri · ${totalVars}</button>` : ''}
            ${cssVars.length ? `<button type="button" class="tab-btn ${defaultTab === 'root' ? 'active' : ''}" id="vdTabRoot">${msIcon('brush', 15)} CSS :root · ${cssVars.length}</button>` : ''}
            <button type="button" class="tab-btn" id="vdTabCode">${msIcon('code', 15)} Özel CSS & Kod${hasSavedCustomCss ? ' <span class="theme-pill accent" style="margin-left:4px;font-size:10.5px;padding:1px 6px;">Kayıtlı</span>' : ''}</button>
          </div>
          ${groups.length ? `
          <div id="vdPaneVars" style="display:${defaultTab === 'vars' ? 'block' : 'none'};">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:8px;flex-wrap:wrap;">
              <input type="text" id="vdSearchVars" placeholder="Değişken ara: dark, header, link, font..." style="max-width:290px;padding:6px 10px;font-size:12.5px;border:1px solid var(--border);border-radius:6px;">
              <button type="button" class="btn-outline btn-sm" id="vdResetAllBtn">${msIcon('undo', 14)} Tümünü Sıfırla</button>
            </div>
            ${groupsHtml}
          </div>` : ''}
          ${cssVars.length ? `
          <div id="vdPaneRoot" style="display:${defaultTab === 'root' ? 'block' : 'none'};">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:8px;flex-wrap:wrap;">
              <small style="color:var(--muted);">Modern temaların <code>:root { --degisken }</code> açık ve koyu mod renklerini doğrudan özelleştirin.</small>
              <input type="text" id="vdSearchRoot" placeholder=":root değişkeni ara: darkBg, link..." style="max-width:260px;padding:6px 10px;font-size:12.5px;border:1px solid var(--border);border-radius:6px;">
            </div>
            ${cssRootHtml}
          </div>` : ''}
          <div id="vdPaneCode" style="display:none;">
            <div class="field">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
                <label style="margin:0;">Özel CSS Ekle</label>
                <button type="button" class="btn-outline btn-sm" id="tcClearCssBtn" style="padding:2px 8px;font-size:11.5px;">CSS'i Temizle</button>
              </div>
              <textarea id="tcCss" class="code-textarea" style="min-height:130px;">${esc(vd.custom_css || '')}</textarea>
              <small style="color:var(--muted);display:block;margin-top:4px;">Girilen özel CSS tema değiştirilse bile siz silene kadar kayıtlı kalır ve aktif temaya uygulanır.</small>
            </div>
            <div class="field"><label>&lt;head&gt; İçi Ek Kod — Font, Meta, Script</label><textarea id="tcHead" class="code-textarea" style="min-height:85px;">${esc(vd.custom_head || '')}</textarea></div>
            <div class="field"><label>&lt;/body&gt; Öncesi Ek Kod — Analytics, JS</label><textarea id="tcFooter" class="code-textarea" style="min-height:85px;">${esc(vd.custom_footer || '')}</textarea></div>
          </div>
        `;
        modalFooter.innerHTML = `<button type="button" class="btn-outline" id="tcCancel">${msIcon('close', 16)} İptal</button><button type="button" class="btn-orange" id="tcSave">${msIcon('check', 16)} Temaya Uygula</button>`;
        const clrXmlCssBtn = document.getElementById('tcClearCssBtn');
        if (clrXmlCssBtn) {
          clrXmlCssBtn.onclick = () => {
            const el = document.getElementById('tcCss');
            if (el) { el.value = ''; el.focus(); }
            toast('Özel CSS alanı temizlendi. Kalıcı olarak silmek için kaydedin.');
          };
        }

        const tVars = document.getElementById('vdTabVars');
        const tRoot = document.getElementById('vdTabRoot');
        const tCode = document.getElementById('vdTabCode');
        const pVars = document.getElementById('vdPaneVars');
        const pRoot = document.getElementById('vdPaneRoot');
        const pCode = document.getElementById('vdPaneCode');
        const showVdTab = (which) => {
          if (tVars) tVars.classList.toggle('active', which === 'vars');
          if (tRoot) tRoot.classList.toggle('active', which === 'root');
          if (tCode) tCode.classList.toggle('active', which === 'code');
          if (pVars) pVars.style.display = which === 'vars' ? 'block' : 'none';
          if (pRoot) pRoot.style.display = which === 'root' ? 'block' : 'none';
          if (pCode) pCode.style.display = which === 'code' ? 'block' : 'none';
        };
        if (tVars) tVars.onclick = () => showVdTab('vars');
        if (tRoot) tRoot.onclick = () => showVdTab('root');
        if (tCode) tCode.onclick = () => showVdTab('code');

        const bindSearch = (inputId, paneEl) => {
          const inp = document.getElementById(inputId);
          if (!inp || !paneEl) return;
          inp.oninput = () => {
            const q = inp.value.trim().toLowerCase();
            paneEl.querySelectorAll('.vd-group').forEach((grp) => {
              let anyVis = false;
              grp.querySelectorAll('.vd-var-row').forEach((row) => {
                const match = !q || (row.dataset.vdSearch || '').includes(q);
                row.style.display = match ? '' : 'none';
                if (match) anyVis = true;
              });
              grp.style.display = anyVis ? '' : 'none';
              if (q && anyVis) grp.open = true;
            });
          };
        };
        bindSearch('vdSearchVars', pVars);
        bindSearch('vdSearchRoot', pRoot);

        modalBody.querySelectorAll('[data-vd-pick]').forEach((pick) => {
          const inp = document.getElementById(pick.dataset.vdPick);
          pick.oninput = () => { inp.value = pick.value.toLowerCase(); };
          inp.oninput = () => { const h = normHex(inp.value); if (h) pick.value = h; };
        });
        modalBody.querySelectorAll('[data-vd-rng]').forEach((rng) => {
          const inp = document.getElementById(rng.dataset.vdRng);
          const unit = rng.dataset.vdUnit || 'px';
          rng.oninput = () => { inp.value = rng.value + unit; };
          inp.oninput = () => { const n = parseInt(inp.value, 10); if (!isNaN(n)) rng.value = n; };
        });
        modalBody.querySelectorAll('[data-vd-bgpick]').forEach((pick) => {
          const inp = document.getElementById(pick.dataset.vdBgpick);
          pick.oninput = () => {
            if (/#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b/.test(inp.value)) {
              inp.value = inp.value.replace(/#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b/, pick.value.toLowerCase());
            } else {
              inp.value = pick.value.toLowerCase() + ' ' + inp.value;
            }
          };
        });
        modalBody.querySelectorAll('[data-vd-reset]').forEach((btn) => {
          btn.onclick = () => {
            const inp = document.getElementById(btn.dataset.vdReset);
            if (!inp) return;
            inp.value = inp.dataset.vdDef || '';
            inp.dispatchEvent(new Event('input'));
          };
        });
        const resetAllBtn = document.getElementById('vdResetAllBtn');
        if (resetAllBtn) {
          resetAllBtn.onclick = () => {
            modalBody.querySelectorAll('[data-vd-name]').forEach((inp) => {
              inp.value = inp.dataset.vdDef || '';
              inp.dispatchEvent(new Event('input'));
            });
            toast('Tüm değişkenler varsayılan değerlere döndürüldü. Kaydetmek için Temaya Uygula\'ya basın.');
          };
        }
        document.getElementById('tcCancel').onclick = closeModal;
        document.getElementById('tcSave').onclick = async () => {
          const varsPayload = {};
          modalBody.querySelectorAll('[data-vd-name]').forEach((inp) => {
            varsPayload[inp.dataset.vdName] = inp.value;
          });
          const cssPayload = {};
          modalBody.querySelectorAll('[data-vd-css]').forEach((inp) => {
            if (inp.value.trim() !== (inp.dataset.vdDef || '').trim()) {
              cssPayload[inp.dataset.vdCss] = inp.value.trim();
            }
          });
          try {
            const res = await apiPost('save_theme_variables', {
              variables: varsPayload,
              css_vars: cssPayload,
              custom_css: document.getElementById('tcCss').value,
              custom_head: document.getElementById('tcHead').value,
              custom_footer: document.getElementById('tcFooter').value
            });
            state.blog = res.blog;
            closeModal();
            toast(`Tema değişkenleri güncellendi · ${res.updated_count || 0} ayar`);
            renderThemeSection();
          } catch (err) { toast(err.message); }
        };
        return;
      }

      // Built-in theme customizer (6 synced HEX pickers + font + sidebar + CSS/Head/Footer)
      const cfg = { ...active.defaults, ...(vd.theme_config || state.blog.theme_config_arr || {}) };
      const hexRow = (id, label, val) => {
        const clean = normHex(val) || '#ffffff';
        return `
          <div class="color-row">
            <label>${label}</label>
            <div class="hex-color-wrap">
              <input type="color" id="${id}" value="${esc(clean)}">
              <input type="text" id="${id}Hex" value="${esc(clean)}" maxlength="7" placeholder="#FF5722" aria-label="${label} HEX">
            </div>
          </div>`;
      };
      modalBody.innerHTML = `
        <div class="color-grid" style="margin-bottom:16px;">
          ${hexRow('tcPrimary', 'Ana Vurgu Rengi', cfg.primary_color)}
          ${hexRow('tcBg', 'Sayfa Arka Planı', cfg.bg_color)}
          ${hexRow('tcSurface', 'Kart Rengi', cfg.surface_color)}
          ${hexRow('tcHeadBg', 'Üstbilgi Arka Planı', cfg.header_bg)}
          ${hexRow('tcHeadTxt', 'Üstbilgi Metin Rengi', cfg.header_text)}
          ${hexRow('tcText', 'Ana Metin Rengi', cfg.text_color)}
        </div>
        <div class="field">
          <label>Yazı Tipi</label>
          <select id="tcFont">
            <option value='Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif' ${String(cfg.font_body || '').includes('Roboto') ? 'selected' : ''}>Roboto</option>
            <option value='Georgia, "Times New Roman", serif' ${String(cfg.font_body || '').includes('Georgia') ? 'selected' : ''}>Georgia Serif</option>
            <option value='Arial, Helvetica, sans-serif' ${String(cfg.font_body || '').includes('Arial') ? 'selected' : ''}>Arial</option>
            <option value='"Segoe UI", system-ui, sans-serif' ${String(cfg.font_body || '').includes('system-ui') ? 'selected' : ''}>Modern Sistem Yazı Tipi</option>
          </select>
        </div>
        <div class="field">
          <label>Kenar Çubuğu Konumu</label>
          <select id="tcSidebar">
            <option value="right" ${cfg.sidebar_position !== 'left' ? 'selected' : ''}>Sağda</option>
            <option value="left" ${cfg.sidebar_position === 'left' ? 'selected' : ''}>Solda</option>
          </select>
        </div>
        <div class="field">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
            <label style="margin:0;">Özel CSS Ekle</label>
            <button type="button" class="btn-outline btn-sm" id="tcClearCssBtn" style="padding:2px 8px;font-size:11.5px;">CSS'i Temizle</button>
          </div>
          <textarea id="tcCss" class="code-textarea" style="min-height:110px;">${esc(vd.custom_css || '')}</textarea>
          <small style="color:var(--muted);display:block;margin-top:4px;">Girilen özel CSS tema değiştirilse bile siz silene kadar kayıtlı kalır ve aktif temaya uygulanır.</small>
        </div>
        <div class="field"><label>&lt;head&gt; İçi Ek Kod</label><textarea id="tcHead" class="code-textarea" style="min-height:70px;">${esc(vd.custom_head || '')}</textarea></div>
        <div class="field"><label>&lt;/body&gt; Öncesi Ek Kod</label><textarea id="tcFooter" class="code-textarea" style="min-height:70px;">${esc(vd.custom_footer || '')}</textarea></div>
      `;
      modalFooter.innerHTML = `<button type="button" class="btn-outline" id="tcCancel">${msIcon('close', 16)} İptal</button><button type="button" class="btn-orange" id="tcSave">${msIcon('check', 16)} Bloga Uygula</button>`;
      const clrBuiltInCssBtn = document.getElementById('tcClearCssBtn');
      if (clrBuiltInCssBtn) {
        clrBuiltInCssBtn.onclick = () => {
          const el = document.getElementById('tcCss');
          if (el) { el.value = ''; el.focus(); }
          toast('Özel CSS alanı temizlendi. Kalıcı olarak silmek için kaydedin.');
        };
      }
      ['tcPrimary', 'tcBg', 'tcSurface', 'tcHeadBg', 'tcHeadTxt', 'tcText'].forEach((id) => {
        const pick = document.getElementById(id);
        const hex = document.getElementById(id + 'Hex');
        if (!pick || !hex) return;
        pick.oninput = () => { hex.value = pick.value.toLowerCase(); };
        hex.oninput = () => { const n = normHex(hex.value); if (n) pick.value = n; };
        hex.onblur = () => { const n = normHex(hex.value); hex.value = n || pick.value; };
      });
      document.getElementById('tcCancel').onclick = closeModal;
      document.getElementById('tcSave').onclick = async () => {
        const valOf = (id) => normHex(document.getElementById(id + 'Hex').value) || document.getElementById(id).value;
        try {
          const res = await apiPost('save_theme_custom', {
            theme_config: {
              primary_color: valOf('tcPrimary'),
              bg_color: valOf('tcBg'),
              surface_color: valOf('tcSurface'),
              header_bg: valOf('tcHeadBg'),
              header_text: valOf('tcHeadTxt'),
              text_color: valOf('tcText'),
              font_body: document.getElementById('tcFont').value,
              sidebar_position: document.getElementById('tcSidebar').value
            },
            custom_css: document.getElementById('tcCss').value,
            custom_head: document.getElementById('tcHead').value,
            custom_footer: document.getElementById('tcFooter').value
          });
          state.blog = res.blog;
          closeModal();
          toast('Tema özelleştirmeleri kaydedildi!');
          renderThemeSection();
        } catch (err) { toast(err.message); }
      };
    } catch (err) {
      modalBody.innerHTML = `<div style="color:var(--red);">${esc(err.message)}</div>`;
    }
  }

  // ---- Fast Windowed Blogger HTML Editor (Zero-Lag on Large XML, Single-Row Bar, Clean Jump List) ----
  async function renderEditHtmlView() {
    ws.innerHTML = '<div class="loading-state">Tema kodu yükleniyor...</div>';
    try {
      const tplData = await apiGet('get_blogger_template');
      const rawXml = tplData.xml != null ? String(tplData.xml) : '';
      let insp = tplData.inspection || {};

      const buildJumpMenuHtml = (inf) => {
        const parts = [];
        if (inf.skin_line > 0) {
          parts.push(`<div class="filter-menu-head">Stil</div>`);
          parts.push(`<button type="button" class="filter-menu-item" data-jump-line="${inf.skin_line}"><span class="filter-menu-item-l">${msIcon('palette', 15)} &lt;b:skin&gt; CSS</span><small>Satır ${inf.skin_line}</small></button>`);
        }
        const widgets = inf.widgets || [];
        if (widgets.length) {
          parts.push(`<div class="filter-menu-head">Widget'lar · ${widgets.length}</div>`);
          widgets.forEach((w) => {
            parts.push(`<button type="button" class="filter-menu-item" data-jump-line="${w.line}"><span class="filter-menu-item-l">${msIcon('widgets', 15)} ${esc(w.id)}</span><small>${esc(w.type)} · ${w.line}</small></button>`);
          });
        }
        const sections = inf.sections || [];
        if (sections.length) {
          parts.push(`<div class="filter-menu-head">Bölümler · ${sections.length}</div>`);
          sections.forEach((sec) => {
            parts.push(`<button type="button" class="filter-menu-item" data-jump-line="${sec.line}"><span class="filter-menu-item-l">${msIcon('article', 15)} ${esc(sec.id)}</span><small>Satır ${sec.line}</small></button>`);
          });
        }
        if (!parts.length) {
          parts.push(`<div style="padding:12px;font-size:12px;color:var(--muted);text-align:center;">Widget veya bölüm bulunamadı.</div>`);
        }
        return parts.join('');
      };

      ws.innerHTML = `
        <div class="html-editor-shell">
          <div class="html-ed-bar">
            <div class="html-ed-left">
              <button type="button" class="icon-btn sm" id="ehBackBtn" title="Tema sayfasına dön">${msIcon('reply', 18)}</button>
              <h3>HTML'yi Düzenle</h3>
              <span class="html-ed-meta" id="ehMeta">${esc(tplData.theme_name || '')}</span>
              <span class="html-ed-status ${insp.xml_valid !== false ? 'ok' : 'warn'}" id="ehXmlStatus">${insp.xml_valid !== false ? 'XML Geçerli' : (insp.xml_warnings || []).length + ' Uyarı'}</span>
            </div>
            <div class="html-ed-right">
              <button type="button" class="icon-btn sm html-ed-jump-btn" id="ehJumpBtn" title="Widget / Bölüme atla" aria-label="Widget veya bölüme atla">${msIcon('widgets', 18)}</button>
              <button type="button" class="icon-btn sm" id="ehToggleReplaceBtn" title="Bul ve Değiştir">${msIcon('search', 18)}</button>
              <button type="button" class="icon-btn sm" id="ehValidateBtn" title="XML Yapısını Doğrula">${msIcon('checklist', 18)}</button>
              <button type="button" class="icon-btn sm" id="ehHistoryBtn" title="Sürüm Geçmişi">${msIcon('history', 18)}</button>
              <button type="button" class="icon-btn sm" id="ehPreviewBtn" title="Cihaz Önizleme">${msIcon('desktop', 18)}</button>
              <a class="icon-btn sm" href="${apiUrl()}?action=export_blogger_theme_xml&blog_id=${state.blogId}" title="XML indir">${msIcon('download', 18)}</a>
              <button type="button" class="btn-orange btn-sm" id="ehSaveBtn">${msIcon('check', 15)} <span>Kaydet</span></button>
            </div>
          </div>
          <div class="filter-menu-pop html-ed-jump-menu" id="ehJumpMenu">${buildJumpMenuHtml(insp)}</div>
          <div class="html-ed-replace-bar" id="ehReplaceBar">
            <input type="search" id="ehFindInput" class="html-ed-search" placeholder="Kodda ara · Enter">
            <input type="text" id="ehReplaceInput" class="html-ed-search" placeholder="Bununla değiştir">
            <button type="button" class="btn-outline btn-sm" id="ehFindNextBtn">Sonraki</button>
            <button type="button" class="btn-outline btn-sm" id="ehReplaceOneBtn">Değiştir</button>
            <button type="button" class="btn-outline btn-sm" id="ehReplaceAllBtn">Tümünü Değiştir</button>
          </div>
          <div class="html-ed-body">
            <div class="html-ed-gutter" id="ehGutter" aria-hidden="true"><div class="html-ed-gutter-inner" id="ehGutterInner"></div></div>
            <div class="html-ed-stage">
              <pre class="html-ed-highlight" id="ehHighlight" aria-hidden="true"></pre>
              <textarea id="ehXmlCode" class="html-ed-area" spellcheck="false" autocomplete="off" autocorrect="off" autocapitalize="off" wrap="off" placeholder="Blogger tema XML / HTML kodunuzu buraya yazın..."></textarea>
            </div>
          </div>
        </div>
      `;

      const area = document.getElementById('ehXmlCode');
      const hlEl = document.getElementById('ehHighlight');
      const gutterInner = document.getElementById('ehGutterInner');
      const metaEl = document.getElementById('ehMeta');
      const statusEl = document.getElementById('ehXmlStatus');
      const jumpBtn = document.getElementById('ehJumpBtn');
      const jumpMenu = document.getElementById('ehJumpMenu');
      const replaceBar = document.getElementById('ehReplaceBar');
      const saveBtn = document.getElementById('ehSaveBtn');

      // Windowed Virtualized Editor State (zero lag even on 10,000+ line Blogger XML themes!)
      const LINE_H = 19;
      const FULL_THRESHOLD = 360;
      const WINDOW_LINES = 220;
      const SHIFT_STEP = 100;
      const EDGE_LINES = 10;

      let allLines = rawXml.replace(/\r\n?/g, '\n').split('\n');
      let lineStates = new Uint8Array(allLines.length);
      let winStart = 0;
      let winEnd = allLines.length <= FULL_THRESHOLD ? allLines.length : Math.min(allLines.length, WINDOW_LINES);
      let activeLine = 1;
      let dirty = false;
      let lastMetaStr = '';
      let lastFindLine = 0;
      let lastFindCol = 0;
      let isShifting = false;
      let hlTimer = null;

      // Fast per-line context map (0=HTML, 1=CSS, 2=JS, |4=inside /*..*/, |8=inside <!--..-->)
      const computeLineStates = () => {
        const len = allLines.length;
        const st = new Uint8Array(len);
        let mode = 0; // 0=HTML, 1=CSS, 2=JS
        let inBlockCom = false;
        let inHtmlCom = false;
        for (let i = 0; i < len; i++) {
          st[i] = mode | (inBlockCom ? 4 : 0) | (inHtmlCom ? 8 : 0);
          const ln = allLines[i];
          if (!ln) continue;
          const low = ln.toLowerCase();
          if (mode === 0) {
            if (inHtmlCom) {
              if (low.includes('-->')) inHtmlCom = false;
            } else {
              const oc = low.lastIndexOf('<!--');
              const cc = low.lastIndexOf('-->');
              if (oc !== -1 && oc > cc) inHtmlCom = true;
            }
            if (!inHtmlCom) {
              const openCss = /<(?:b:skin|b:template-skin|style)(?:\s[^>]*)?>/i.exec(ln);
              const openJs = /<script(?:\s[^>]*)?>/i.exec(ln);
              if (openCss && (!openJs || openCss.index < openJs.index)) {
                const afterOpen = low.slice(openCss.index + openCss[0].length);
                if (!/<\/(?:b:skin|b:template-skin|style)\s*>/i.test(afterOpen)) {
                  mode = 1;
                  const ocm = afterOpen.lastIndexOf('/*');
                  const ccm = afterOpen.lastIndexOf('*/');
                  if (ocm !== -1 && ocm > ccm) inBlockCom = true;
                }
              } else if (openJs && !/\/>$/.test(openJs[0])) {
                const afterOpen = low.slice(openJs.index + openJs[0].length);
                if (!/<\/script\s*>/i.test(afterOpen)) {
                  mode = 2;
                  const ocm = afterOpen.lastIndexOf('/*');
                  const ccm = afterOpen.lastIndexOf('*/');
                  if (ocm !== -1 && ocm > ccm) inBlockCom = true;
                }
              }
            }
          } else {
            const closeRe = mode === 1 ? /<\/(?:b:skin|b:template-skin|style)\s*>/i : /<\/script\s*>/i;
            if (closeRe.test(ln)) {
              mode = 0;
              inBlockCom = false;
            } else {
              let p = 0;
              while (p < ln.length) {
                if (inBlockCom) {
                  const endC = ln.indexOf('*/', p);
                  if (endC === -1) break;
                  inBlockCom = false;
                  p = endC + 2;
                } else {
                  const stC = ln.indexOf('/*', p);
                  if (stC === -1) break;
                  const endC = ln.indexOf('*/', stC + 2);
                  if (endC === -1) {
                    inBlockCom = true;
                    break;
                  }
                  p = endC + 2;
                }
              }
            }
          }
        }
        lineStates = st;
      };

      // Full-fledged Google Blogger (CodeMirror 5 Default) XML/HTML + CSS + JS syntax highlighter
      const escHl = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      const highlightAttrs = (raw) => raw.replace(
        /(\s+)((?:expr:|b:|xmlns:)?[a-zA-Z0-9_:-]+)(\s*=\s*)("[^"]*"|'[^']*')/g,
        (_, sp, name, eq, val) => {
          const cls = /^(expr:|b:|xmlns:)/i.test(name) ? 'hl-expr' : 'hl-attr';
          return `${sp}<span class="${cls}">${escHl(name)}</span>${escHl(eq)}<span class="hl-str">${escHl(val)}</span>`;
        }
      );

      const CSS_TAG_SEL_SET = new Set([
        'html','body','div','span','a','p','h1','h2','h3','h4','h5','h6','header','footer','nav','main',
        'section','article','aside','img','ul','ol','li','dl','dt','dd','table','thead','tbody','tr','td','th',
        'form','input','button','textarea','select','option','label','fieldset','svg','path','iframe','video',
        'audio','canvas','figure','figcaption','blockquote','pre','code','hr','br','b','i','em','strong','small','sub','sup'
      ]);

      const highlightCssValue = (val) => {
        const valRe = /("[^"]*"|'[^']*'|\/\*[\s\S]*?(?:\*\/|$)|\$\([a-zA-Z0-9_.-]+\)|\$[a-zA-Z0-9_.-]+|--[a-zA-Z0-9_-]+|!important\b|#[0-9a-fA-F]{3,8}\b|\b(?:url|var|calc|rgba?|hsla?|linear-gradient|radial-gradient|clamp|min|max|repeat|minmax|translate3d|translateX|translateY|scale|rotate|cubic-bezier)(?=\s*\()|-?\d+(?:\.\d+)?(?:px|em|rem|%|vh|vw|vmin|vmax|ch|s|ms|deg|fr|pt)?\b|\b(?:none|auto|inherit|initial|unset|block|inline|inline-block|inline-flex|flex|grid|table|relative|absolute|fixed|sticky|static|hidden|visible|scroll|clip|solid|dashed|dotted|transparent|currentColor|center|left|right|top|bottom|nowrap|wrap|pointer|default|bold|normal|italic|cover|contain|both|all|ease|ease-in|ease-out|ease-in-out|linear|space-between|space-around|flex-start|flex-end|stretch|column|row|border-box|content-box|sans-serif|serif|monospace)\b)/gi;
        let out = '';
        let last = 0;
        let m;
        while ((m = valRe.exec(val)) !== null) {
          if (m.index > last) out += escHl(val.slice(last, m.index));
          const t = m[0];
          if (t.startsWith('/*')) out += `<span class="hl-com">${escHl(t)}</span>`;
          else if (t[0] === '"' || t[0] === "'") out += `<span class="hl-str">${escHl(t)}</span>`;
          else if (t[0] === '$' || t.startsWith('--')) out += `<span class="hl-var">${escHl(t)}</span>`;
          else if (/^!important$/i.test(t)) out += `<span class="hl-css-imp">${escHl(t)}</span>`;
          else if (t[0] === '#') out += `<span class="hl-css-color">${escHl(t)}</span>`;
          else if (/^-?\d/.test(t)) out += `<span class="hl-num">${escHl(t)}</span>`;
          else if (val[valRe.lastIndex] === '(') out += `<span class="hl-css-fn">${escHl(t)}</span>`;
          else out += `<span class="hl-atom">${escHl(t)}</span>`;
          last = valRe.lastIndex;
        }
        if (last < val.length) out += escHl(val.slice(last));
        return out;
      };

      const highlightCssSegment = (seg) => {
        if (!seg) return '';
        const cssRe = /(\/\*[\s\S]*?(?:\*\/|$)|<!\[CDATA\[|\]\]>|<\/?(?:b:[a-zA-Z0-9_-]+|data:[a-zA-Z0-9_.-]+)(?:\s[^>]*)?\/?>|@[a-zA-Z-]+|\$\([a-zA-Z0-9_.-]+\)|"[^"]*"|'[^']*'|((?:--|[a-zA-Z-])[a-zA-Z0-9_-]*)(\s*:\s*)([^;{}]+)(?=[;}]|$)|(#[a-zA-Z0-9_-]+)|(\.[a-zA-Z0-9_-]+)|(:{1,2}[a-zA-Z0-9_-]+)|\b([a-zA-Z][a-zA-Z0-9]*)\b|[{}();])/g;
        let out = '';
        let last = 0;
        let m;
        while ((m = cssRe.exec(seg)) !== null) {
          if (m.index > last) out += escHl(seg.slice(last, m.index));
          const tok = m[0];
          if (tok.startsWith('/*') || tok === '<![CDATA[' || tok === ']]>') {
            out += `<span class="hl-com">${escHl(tok)}</span>`;
          } else if (tok.startsWith('<')) {
            const tm = tok.match(/^(<\/?)([a-zA-Z0-9_:.-]+)([\s\S]*?)(\/?>)$/);
            if (tm) {
              const attrHtml = tm[3] ? highlightAttrs(tm[3]) : '';
              out += `<span class="hl-btag">${escHl(tm[1] + tm[2])}</span>${attrHtml}<span class="hl-btag">${escHl(tm[4])}</span>`;
            } else {
              out += escHl(tok);
            }
          } else if (tok[0] === '@') {
            out += `<span class="hl-css-at">${escHl(tok)}</span>`;
          } else if (tok.startsWith('$(')) {
            out += `<span class="hl-var">${escHl(tok)}</span>`;
          } else if (tok[0] === '"' || tok[0] === "'") {
            out += `<span class="hl-str">${escHl(tok)}</span>`;
          } else if (m[2] !== undefined) {
            if (m[3] === ':' && /,\s*$/.test(m[4])) {
              const baseTag = CSS_TAG_SEL_SET.has(m[2].toLowerCase()) ? `<span class="hl-tag">${escHl(m[2])}</span>` : escHl(m[2]);
              out += `${baseTag}<span class="hl-css-pseudo">${escHl(m[3] + m[4].replace(/,\s*$/, ''))}</span><span class="hl-punc">,</span>`;
            } else {
              const pCls = m[2].startsWith('--') ? 'hl-var' : 'hl-css-prop';
              out += `<span class="${pCls}">${escHl(m[2])}</span><span class="hl-punc">${escHl(m[3])}</span>${highlightCssValue(m[4])}`;
            }
          } else if (m[5] !== undefined) {
            out += `<span class="hl-css-id">${escHl(m[5])}</span>`;
          } else if (m[6] !== undefined) {
            out += `<span class="hl-css-cls">${escHl(m[6])}</span>`;
          } else if (m[7] !== undefined) {
            out += `<span class="hl-css-pseudo">${escHl(m[7])}</span>`;
          } else if (m[8] !== undefined) {
            out += CSS_TAG_SEL_SET.has(m[8].toLowerCase()) ? `<span class="hl-tag">${escHl(m[8])}</span>` : escHl(m[8]);
          } else if (tok.length === 1 && '{}();'.includes(tok)) {
            out += `<span class="hl-punc">${escHl(tok)}</span>`;
          } else {
            out += escHl(tok);
          }
          last = cssRe.lastIndex;
        }
        if (last < seg.length) out += escHl(seg.slice(last));
        return out;
      };

      const highlightJsSegment = (seg) => {
        if (!seg) return '';
        const jsRe = /(\/\*[\s\S]*?(?:\*\/|$)|\/\/[^\n]*|<!\[CDATA\[|\]\]>|<\/?(?:b:[a-zA-Z0-9_-]+|data:[a-zA-Z0-9_.-]+)(?:\s[^>]*)?\/?>|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`(?:\\.|[^`\\])*`|\b(?:function|var|let|const|return|if|else|for|while|do|switch|case|default|break|continue|try|catch|finally|throw|new|typeof|instanceof|void|delete|in|of|this|class|extends|super|async|await|import|export|from)\b|\b(?:true|false|null|undefined|NaN|Infinity)\b|\b(?:window|document|console|Math|JSON|Array|Object|String|Number|Boolean|Date|RegExp|Promise|Map|Set|URL|FormData|fetch|setTimeout|setInterval|clearTimeout|clearInterval|parseInt|parseFloat)\b|\b0x[0-9a-fA-F]+\b|\b\d+(?:\.\d+)?\b)/g;
        let out = '';
        let last = 0;
        let m;
        while ((m = jsRe.exec(seg)) !== null) {
          if (m.index > last) out += escHl(seg.slice(last, m.index));
          const t = m[0];
          if (t.startsWith('/*') || t.startsWith('//') || t === '<![CDATA[' || t === ']]>') {
            out += `<span class="hl-com">${escHl(t)}</span>`;
          } else if (t.startsWith('<')) {
            const tm = t.match(/^(<\/?)([a-zA-Z0-9_:.-]+)([\s\S]*?)(\/?>)$/);
            if (tm) {
              const attrHtml = tm[3] ? highlightAttrs(tm[3]) : '';
              out += `<span class="hl-btag">${escHl(tm[1] + tm[2])}</span>${attrHtml}<span class="hl-btag">${escHl(tm[4])}</span>`;
            } else {
              out += escHl(t);
            }
          } else if (t[0] === '"' || t[0] === "'" || t[0] === '`') {
            out += `<span class="hl-str">${escHl(t)}</span>`;
          } else if (/^(?:0x|\d)/.test(t)) {
            out += `<span class="hl-num">${escHl(t)}</span>`;
          } else if (/^(?:true|false|null|undefined|NaN|Infinity)$/.test(t)) {
            out += `<span class="hl-atom">${escHl(t)}</span>`;
          } else if (/^(?:window|document|console|Math|JSON|Array|Object|String|Number|Boolean|Date|RegExp|Promise|Map|Set|URL|FormData|fetch|setTimeout|setInterval|clearTimeout|clearInterval|parseInt|parseFloat)$/.test(t)) {
            out += `<span class="hl-def">${escHl(t)}</span>`;
          } else {
            out += `<span class="hl-kw">${escHl(t)}</span>`;
          }
          last = jsRe.lastIndex;
        }
        if (last < seg.length) out += escHl(seg.slice(last));
        return out;
      };

      const highlightCssLine = (line, startInCom) => {
        if (!line) return ' ';
        const MAX_HL = 3200;
        const head = line.length > MAX_HL ? line.slice(0, MAX_HL) : line;
        const tail = line.length > MAX_HL ? escHl(line.slice(MAX_HL)) : '';
        const closeM = /<\/(?:b:skin|b:template-skin|style)\s*>/i.exec(head);
        if (closeM) {
          const before = head.slice(0, closeM.index);
          const tagStr = closeM[0];
          const after = head.slice(closeM.index + tagStr.length);
          const isB = /^<\/b:/i.test(tagStr);
          return (before ? highlightCssLine(before, startInCom) : '')
            + `<span class="${isB ? 'hl-btag' : 'hl-tag'}">${escHl(tagStr)}</span>`
            + (after ? highlightHtmlSegment(after) : '')
            + tail;
        }
        if (startInCom) {
          const endIdx = head.indexOf('*/');
          if (endIdx === -1) {
            return `<span class="hl-com">${escHl(head)}</span>${tail}`;
          }
          return `<span class="hl-com">${escHl(head.slice(0, endIdx + 2))}</span>` + highlightCssSegment(head.slice(endIdx + 2)) + tail;
        }
        return highlightCssSegment(head) + tail;
      };

      const highlightJsLine = (line, startInCom) => {
        if (!line) return ' ';
        const MAX_HL = 3200;
        const head = line.length > MAX_HL ? line.slice(0, MAX_HL) : line;
        const tail = line.length > MAX_HL ? escHl(line.slice(MAX_HL)) : '';
        const closeM = /<\/script\s*>/i.exec(head);
        if (closeM) {
          const before = head.slice(0, closeM.index);
          const tagStr = closeM[0];
          const after = head.slice(closeM.index + tagStr.length);
          return (before ? highlightJsLine(before, startInCom) : '')
            + `<span class="hl-tag">${escHl(tagStr)}</span>`
            + (after ? highlightHtmlSegment(after) : '')
            + tail;
        }
        if (startInCom) {
          const endIdx = head.indexOf('*/');
          if (endIdx === -1) {
            return `<span class="hl-com">${escHl(head)}</span>${tail}`;
          }
          return `<span class="hl-com">${escHl(head.slice(0, endIdx + 2))}</span>` + highlightJsSegment(head.slice(endIdx + 2)) + tail;
        }
        return highlightJsSegment(head) + tail;
      };

      const highlightHtmlSegment = (head) => {
        const tokenRe = /(<!--[\s\S]*?(?:-->|$)|<!\[CDATA\[[\s\S]*?(?:\]\]>|$)|<\?xml[\s\S]*?(?:\?>|$)|<!DOCTYPE[^>]*>|\/\*[\s\S]*?(?:\*\/|$)|<\/?(?:b:[a-zA-Z0-9_-]+|data:[a-zA-Z0-9_.-]+)(?:\s[^>]*)?\/?>|<\/?[a-zA-Z][a-zA-Z0-9_:-]*(?:\s[^>]*)?\/?>|\$\([a-zA-Z0-9_.-]+\))/gi;
        let out = '';
        let last = 0;
        let m;
        while ((m = tokenRe.exec(head)) !== null) {
          if (m.index > last) {
            out += escHl(head.slice(last, m.index));
          }
          const tok = m[0];
          if (tok.startsWith('<!--') || tok.startsWith('<![CDATA[') || tok.startsWith('/*')) {
            out += `<span class="hl-com">${escHl(tok)}</span>`;
          } else if (/^<\?xml|^<!DOCTYPE/i.test(tok)) {
            out += `<span class="hl-meta">${escHl(tok)}</span>`;
          } else if (tok.startsWith('$(')) {
            out += `<span class="hl-var">${escHl(tok)}</span>`;
          } else if (tok.startsWith('<')) {
            const tm = tok.match(/^(<\/?)([a-zA-Z0-9_:.-]+)([\s\S]*?)(\/?>)$/);
            if (tm) {
              const isBlogger = /^(b:|data:)/i.test(tm[2]);
              const tagCls = isBlogger ? 'hl-btag' : 'hl-tag';
              const attrHtml = tm[3] ? highlightAttrs(tm[3]) : '';
              out += `<span class="${tagCls}">${escHl(tm[1] + tm[2])}</span>${attrHtml}<span class="${tagCls}">${escHl(tm[4])}</span>`;
            } else {
              out += escHl(tok);
            }
          } else {
            out += escHl(tok);
          }
          last = tokenRe.lastIndex;
        }
        if (last < head.length) {
          out += escHl(head.slice(last));
        }
        return out;
      };

      const highlightBloggerLine = (line, stFlags = 0) => {
        if (!line) return ' ';
        const mode = stFlags & 3;
        const inBlockCom = (stFlags & 4) !== 0;
        const inHtmlCom = (stFlags & 8) !== 0;
        if (mode === 1) return highlightCssLine(line, inBlockCom);
        if (mode === 2) return highlightJsLine(line, inBlockCom);

        const MAX_HL = 3200;
        const head = line.length > MAX_HL ? line.slice(0, MAX_HL) : line;
        const tail = line.length > MAX_HL ? escHl(line.slice(MAX_HL)) : '';
        if (inHtmlCom) {
          const endC = head.indexOf('-->');
          if (endC === -1) return `<span class="hl-com">${escHl(head)}</span>${tail}`;
          return `<span class="hl-com">${escHl(head.slice(0, endC + 3))}</span>` + highlightHtmlSegment(head.slice(endC + 3)) + tail;
        }
        const inlineStyleM = /(<(?:style|b:skin|b:template-skin)(?:\s[^>]*)?>)([\s\S]*?)(<\/(?:style|b:skin|b:template-skin)\s*>|$)/i.exec(head);
        if (inlineStyleM) {
          const pre = head.slice(0, inlineStyleM.index);
          const post = head.slice(inlineStyleM.index + inlineStyleM[0].length);
          return (pre ? highlightHtmlSegment(pre) : '')
            + highlightHtmlSegment(inlineStyleM[1])
            + (inlineStyleM[2] ? highlightCssSegment(inlineStyleM[2]) : '')
            + (inlineStyleM[3] ? highlightHtmlSegment(inlineStyleM[3]) : '')
            + (post ? highlightHtmlSegment(post) : '')
            + tail;
        }
        const inlineJsM = /(<script(?:\s[^>]*)?>)([\s\S]*?)(<\/script\s*>|$)/i.exec(head);
        if (inlineJsM && !/\/>$/.test(inlineJsM[1])) {
          const pre = head.slice(0, inlineJsM.index);
          const post = head.slice(inlineJsM.index + inlineJsM[0].length);
          return (pre ? highlightHtmlSegment(pre) : '')
            + highlightHtmlSegment(inlineJsM[1])
            + (inlineJsM[2] ? highlightJsSegment(inlineJsM[2]) : '')
            + (inlineJsM[3] ? highlightHtmlSegment(inlineJsM[3]) : '')
            + (post ? highlightHtmlSegment(post) : '')
            + tail;
        }
        return highlightHtmlSegment(head) + tail;
      };

      const updateMeta = () => {
        const total = allLines.length;
        const rangeTxt = total > FULL_THRESHOLD ? ` · ${winStart + 1}–${winEnd}/${total}` : ` · ${total} satır`;
        const nextStr = `${tplData.theme_name || 'Tema'}${rangeTxt}${dirty ? ' · Değiştirildi' : ''}`;
        if (nextStr !== lastMetaStr) {
          lastMetaStr = nextStr;
          metaEl.textContent = nextStr;
        }
      };

      const flushWindow = () => {
        const curWinLines = area.value.replace(/\r\n?/g, '\n').split('\n');
        allLines.splice(winStart, winEnd - winStart, ...curWinLines);
        winEnd = winStart + curWinLines.length;
        computeLineStates();
      };

      const syncScrollTransforms = () => {
        const st = area.scrollTop;
        const sl = area.scrollLeft;
        hlEl.style.transform = `translate3d(${-sl}px, ${-st}px, 0)`;
        gutterInner.style.transform = `translate3d(0, ${-st}px, 0)`;
      };

      const paintHighlightAndGutter = () => {
        const winSlice = allLines.slice(winStart, winEnd);
        const hlParts = new Array(winSlice.length);
        const gutParts = new Array(winSlice.length);
        for (let i = 0; i < winSlice.length; i++) {
          const absIdx = winStart + i;
          const ln = absIdx + 1;
          const act = (ln === activeLine) ? ' is-active' : '';
          gutParts[i] = `<div class="html-ed-ln${act}">${ln}</div>`;
          hlParts[i] = `<span class="html-ed-hl-line${act}">${highlightBloggerLine(winSlice[i], lineStates[absIdx] || 0)}</span>`;
        }
        gutterInner.innerHTML = gutParts.join('');
        hlEl.innerHTML = hlParts.join('');
        syncScrollTransforms();
      };

      computeLineStates();

      const loadWindow = (startIdx, focusRelLine = -1, selCol = 0, selLen = 0) => {
        const total = allLines.length;
        if (total <= FULL_THRESHOLD) {
          winStart = 0;
          winEnd = total;
        } else {
          winStart = Math.max(0, Math.min(total - Math.min(total, WINDOW_LINES), startIdx));
          winEnd = Math.min(total, winStart + WINDOW_LINES);
        }
        isShifting = true;
        area.value = allLines.slice(winStart, winEnd).join('\n');
        paintHighlightAndGutter();
        updateMeta();

        if (focusRelLine >= 0) {
          const winLines = allLines.slice(winStart, winEnd);
          const rel = Math.max(0, Math.min(winLines.length - 1, focusRelLine));
          let charPos = 0;
          for (let i = 0; i < rel; i++) {
            charPos += winLines[i].length + 1;
          }
          const lineLen = (winLines[rel] || '').length;
          const sFrom = charPos + Math.max(0, Math.min(lineLen, selCol));
          const sTo = selLen > 0 ? Math.min(charPos + lineLen, sFrom + selLen) : sFrom;
          const targetTop = Math.max(0, (rel - 3) * LINE_H);
          area.scrollTop = targetTop;
          area.scrollLeft = 0;
          syncScrollTransforms();
          try {
            area.focus({ preventScroll: true });
          } catch (_) {
            area.focus();
          }
          area.setSelectionRange(sFrom, sTo);
          // Re-apply scrollTop in case mobile browser nudged it on selection
          area.scrollTop = targetTop;
          syncScrollTransforms();
        }
        isShifting = false;
      };

      const getFullXml = () => {
        flushWindow();
        return allLines.join('\n');
      };

      // Initial render (instant!)
      loadWindow(0);
      area.scrollTop = 0;
      syncScrollTransforms();

      // Debounced syntax re-highlight on typing (zero keystroke lag!)
      area.addEventListener('input', () => {
        if (!dirty) dirty = true;
        clearTimeout(hlTimer);
        hlTimer = setTimeout(() => {
          flushWindow();
          paintHighlightAndGutter();
          updateMeta();
        }, 55);
      });

      // GPU-accelerated scroll sync + seamless auto-paging at window boundaries for large files
      area.addEventListener('scroll', () => {
        syncScrollTransforms();
        if (isShifting || allLines.length <= FULL_THRESHOLD) return;
        const maxScroll = Math.max(0, area.scrollHeight - area.clientHeight);
        if (maxScroll <= 0) return;
        const edgePx = EDGE_LINES * LINE_H;
        if (area.scrollTop > maxScroll - edgePx && winEnd < allLines.length) {
          const prevTop = area.scrollTop;
          const prevLeft = area.scrollLeft;
          flushWindow();
          const nextStart = Math.min(allLines.length - WINDOW_LINES, winStart + SHIFT_STEP);
          const delta = nextStart - winStart;
          if (delta > 0) {
            isShifting = true;
            winStart = nextStart;
            winEnd = Math.min(allLines.length, winStart + WINDOW_LINES);
            area.value = allLines.slice(winStart, winEnd).join('\n');
            paintHighlightAndGutter();
            updateMeta();
            area.scrollTop = Math.max(0, prevTop - delta * LINE_H);
            area.scrollLeft = prevLeft;
            syncScrollTransforms();
            isShifting = false;
          }
        } else if (area.scrollTop < edgePx && winStart > 0) {
          const prevTop = area.scrollTop;
          const prevLeft = area.scrollLeft;
          flushWindow();
          const nextStart = Math.max(0, winStart - SHIFT_STEP);
          const delta = winStart - nextStart;
          if (delta > 0) {
            isShifting = true;
            winStart = nextStart;
            winEnd = Math.min(allLines.length, winStart + WINDOW_LINES);
            area.value = allLines.slice(winStart, winEnd).join('\n');
            paintHighlightAndGutter();
            updateMeta();
            area.scrollTop = prevTop + delta * LINE_H;
            area.scrollLeft = prevLeft;
            syncScrollTransforms();
            isShifting = false;
          }
        }
      }, { passive: true });

      const jumpToLine = (lineNum, selectStartCol = 0, selectLen = 0) => {
        flushWindow();
        const total = Math.max(1, allLines.length);
        const ln = Math.max(1, Math.min(total, parseInt(lineNum, 10) || 1));
        const targetIdx = ln - 1;
        activeLine = ln;
        const desiredStart = total <= FULL_THRESHOLD ? 0 : Math.max(0, targetIdx - 35);
        requestAnimationFrame(() => {
          loadWindow(desiredStart, targetIdx - (total <= FULL_THRESHOLD ? 0 : Math.min(total - Math.min(total, WINDOW_LINES), desiredStart)), selectStartCol, selectLen);
        });
      };

      const closeJumpMenu = () => jumpMenu.classList.remove('open');
      const bindJumpMenuItems = () => {
        jumpMenu.querySelectorAll('[data-jump-line]').forEach((b) => {
          b.onclick = () => {
            const ln = parseInt(b.dataset.jumpLine, 10);
            closeJumpMenu();
            if (ln > 0) jumpToLine(ln);
          };
        });
      };
      bindJumpMenuItems();
      if (jumpBtn && jumpMenu) {
        jumpBtn.onclick = (e) => {
          e.stopPropagation();
          const willOpen = !jumpMenu.classList.contains('open');
          closeJumpMenu();
          if (willOpen) {
            const r = jumpBtn.getBoundingClientRect();
            const menuW = Math.min(280, window.innerWidth - 24);
            jumpMenu.style.top = (r.bottom + 6) + 'px';
            jumpMenu.style.left = Math.min(window.innerWidth - menuW - 12, Math.max(12, r.left)) + 'px';
            jumpMenu.classList.add('open');
            setTimeout(() => document.addEventListener('click', closeJumpMenu, { once: true }), 0);
          }
        };
      }

      document.getElementById('ehToggleReplaceBtn').onclick = () => {
        replaceBar.classList.toggle('open');
        if (replaceBar.classList.contains('open')) document.getElementById('ehFindInput').focus();
      };

      area.addEventListener('keydown', (e) => {
        if (e.key === 'Tab') {
          e.preventDefault();
          const s = area.selectionStart, en = area.selectionEnd;
          if (typeof area.setRangeText === 'function') {
            area.setRangeText('  ', s, en, 'end');
          } else {
            area.value = area.value.substring(0, s) + '  ' + area.value.substring(en);
            area.selectionStart = area.selectionEnd = s + 2;
          }
          dirty = true;
          flushWindow();
          paintHighlightAndGutter();
          updateMeta();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
          e.preventDefault();
          saveBtn.click();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'f') {
          e.preventDefault();
          replaceBar.classList.add('open');
          document.getElementById('ehFindInput').focus();
        }
      });

      // Full-file Find & Replace across allLines (zero lag on large XML!)
      const findIn = document.getElementById('ehFindInput');
      const repIn = document.getElementById('ehReplaceInput');
      const doFindNext = () => {
        const q = findIn.value;
        if (!q) return false;
        flushWindow();
        const ql = q.toLowerCase();
        const total = allLines.length;
        for (let pass = 0; pass < 2; pass++) {
          const startL = pass === 0 ? lastFindLine : 0;
          const endL = pass === 0 ? total : Math.min(total, lastFindLine + 1);
          for (let i = startL; i < endL; i++) {
            const fromCol = (pass === 0 && i === lastFindLine) ? lastFindCol : 0;
            const c = allLines[i].toLowerCase().indexOf(ql, fromCol);
            if (c !== -1) {
              lastFindLine = i;
              lastFindCol = c + ql.length;
              jumpToLine(i + 1, c, q.length);
              return true;
            }
          }
        }
        toast('Bulunamadı: ' + q);
        return false;
      };
      findIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); doFindNext(); } });
      findIn.addEventListener('input', () => { lastFindLine = 0; lastFindCol = 0; });
      document.getElementById('ehFindNextBtn').onclick = doFindNext;
      document.getElementById('ehReplaceOneBtn').onclick = () => {
        const q = findIn.value;
        if (!q) return;
        const s = area.selectionStart, en = area.selectionEnd;
        const sel = area.value.substring(s, en);
        if (sel.toLowerCase() === q.toLowerCase()) {
          const r = repIn.value;
          if (typeof area.setRangeText === 'function') {
            area.setRangeText(r, s, en, 'select');
          } else {
            area.value = area.value.substring(0, s) + r + area.value.substring(en);
            area.setSelectionRange(s, s + r.length);
          }
          dirty = true;
          flushWindow();
          paintHighlightAndGutter();
          updateMeta();
        }
        doFindNext();
      };
      document.getElementById('ehReplaceAllBtn').onclick = () => {
        const q = findIn.value;
        if (!q) return;
        flushWindow();
        const rep = repIn.value;
        let count = 0;
        for (let i = 0; i < allLines.length; i++) {
          if (allLines[i].includes(q)) {
            const parts = allLines[i].split(q);
            count += parts.length - 1;
            allLines[i] = parts.join(rep);
          }
        }
        if (count === 0) { toast('Eşleşme bulunamadı.'); return; }
        dirty = true;
        lastFindLine = 0;
        lastFindCol = 0;
        loadWindow(winStart);
        toast(`${count} eşleşme değiştirildi.`);
      };

      // Validate XML Structure without saving
      document.getElementById('ehValidateBtn').onclick = async () => {
        try {
          const res = await apiPost('validate_blogger_template', { xml: getFullXml() });
          insp = res.inspection || {};
          jumpMenu.innerHTML = buildJumpMenuHtml(insp);
          bindJumpMenuItems();
          if (insp.xml_valid) {
            statusEl.className = 'html-ed-status ok';
            statusEl.textContent = 'XML Geçerli';
            toast(`XML geçerli · ${insp.section_count} bölüm · ${insp.widget_count} widget · ${insp.var_count} değişken`);
          } else {
            statusEl.className = 'html-ed-status warn';
            statusEl.textContent = `${(insp.xml_warnings || []).length} Uyarı`;
            openModal({
              title: 'XML Doğrulama Uyarıları',
              bodyHtml: `<ul style="margin:0;padding-left:20px;line-height:1.7;">${(insp.xml_warnings || []).map((w) => `<li>${esc(w)}</li>`).join('')}</ul>`,
              footerHtml: `<button type="button" class="btn-orange" id="evClose">Tamam</button>`
            });
            document.getElementById('evClose').onclick = closeModal;
          }
        } catch (err) { toast(err.message); }
      };

      document.getElementById('ehHistoryBtn').onclick = () => openThemeHistoryModal();
      document.getElementById('ehPreviewBtn').onclick = () => openDevicePreviewModal();
      document.getElementById('ehBackBtn').onclick = () => {
        if (dirty && !confirm('Kaydedilmemiş değişiklikler var. Çıkmak istiyor musunuz?')) return;
        renderThemeSection();
      };
      saveBtn.onclick = async () => {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Kaydediliyor...';
        try {
          const res = await apiPost('save_blogger_template', { xml: getFullXml() });
          state.blog = res.blog;
          dirty = false;
          insp = res.inspection || insp;
          jumpMenu.innerHTML = buildJumpMenuHtml(insp);
          bindJumpMenuItems();
          statusEl.className = 'html-ed-status ' + (insp.xml_valid !== false ? 'ok' : 'warn');
          statusEl.textContent = insp.xml_valid !== false ? 'XML Geçerli' : `${(insp.xml_warnings || []).length} Uyarı`;
          updateMeta(true);
          toast(`Tema kodu kaydedildi · ${res.section_count || 0} bölüm · ${res.synced_widgets || 0} widget`);
        } catch (err) {
          toast('Kaydetme hatası: ' + err.message);
        } finally {
          saveBtn.disabled = false;
          saveBtn.innerHTML = `${msIcon('check', 15)} <span>Kaydet</span>`;
        }
      };
    } catch (err) {
      toast(err.message);
      renderThemeSection();
    }
  }

  // ==================== 7. SETTINGS (ROLE-BASED VISIBILITY & COMPACT) ====================
  function renderSettingsSection() {
    const b = state.blog;
    const s = b.settings_arr || {};
    const ico = (n) => `<span class="setting-ico">${msIcon(n, 18)}</span>`;
    const isAdm = isAdminUser();
    const canBasic = canDo('settings_basic') || canDo('settings_posts');
    const canSecurity = canDo('settings_security');
    const canUrls = canDo('settings_urls');
    const canComments = canDo('settings_comments');
    const canMail = canDo('settings_mail');
    const canSeo = canDo('settings_seo');
    const canManage = canDo('settings_manage');

    const groupsHtml = [];

    if (canBasic) {
      groupsHtml.push(`
      <div class="settings-group">
        <div class="settings-group-title">${msIcon('settings', 16)} Temel</div>
        <div class="setting-row" id="editBlogInfoRow">
          ${ico('edit')}
          <div class="setting-info">
            <div class="setting-label">Blog bilgileri</div>
            <div class="setting-value">${esc(b.title)}${b.description ? ' · ' + esc(b.description.slice(0, 80)) : ''}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="editFaviconRow">
          ${ico('image')}
          <div class="setting-info"><div class="setting-label">Site simgesi</div><div class="setting-value">${esc(s.favicon || 'Varsayılan')}</div></div>
          <span class="setting-action">${msIcon('upload', 16)}${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row setting-row-static">
          ${ico('image')}
          <div class="setting-info"><div class="setting-label">Resimleri Lightbox ile aç</div></div>
          <label class="switch"><input type="checkbox" data-toggle-setting="lightbox_enabled" ${s.lightbox_enabled ? 'checked' : ''}><span class="slider"></span></label>
        </div>
        <div class="setting-row" id="editSearchVisibleRow">
          ${ico('search')}
          <div class="setting-info">
            <div class="setting-label">Arama motorlarında görünür</div>
            <div class="setting-value">${s.search_visible ? 'Aktif · Arama motorları blogunuzu dizine ekleyebilir' : 'Kapalı · Sayfalara noindex etiketi eklenir'}</div>
          </div>
          <label class="switch" title="Arama motorlarında görünürlüğü aç/kapat"><input type="checkbox" data-toggle-setting="search_visible" ${s.search_visible ? 'checked' : ''}><span class="slider"></span></label>
        </div>
        <div class="setting-row" id="editComingSoonRow">
          ${ico('schedule')}
          <div class="setting-info">
            <div class="setting-label">Yakında modu</div>
            <div class="setting-value">${s.coming_soon_enabled ? 'Aktif — ' + esc(s.coming_soon_title || 'Açılış sayfası görünür') : 'Kapalı · Tasarımı özelleştirmek için tıklayın'}</div>
          </div>
          <label class="switch" title="Yakında modunu aç/kapat"><input type="checkbox" data-toggle-setting="coming_soon_enabled" ${s.coming_soon_enabled ? 'checked' : ''}><span class="slider"></span></label>
        </div>
        <div class="setting-row" id="editReaderAccessRow">
          ${ico('visibility')}
          <div class="setting-info">
            <div class="setting-label">Okuyucu erişimi</div>
            <div class="setting-value">${s.reader_access === 'private' ? 'Özel okuyucular · Sadece aboneler' : 'Herkese açık'}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
      </div>`);
    }

    {
      const pfList = Array.isArray(s.protected_files_list) ? s.protected_files_list : ['install', 'llms', 'robots', 'ads', 'sitemap', 'feeds'];
      const my2faOn = !!(state.user && parseInt(state.user.totp_enabled || 0, 10));
      const my2faMeth = (state.user && state.user.totp_method === 'email') ? 'E-posta Kodu' : 'Kimlik Doğrulayıcı';
      const polSummary = [
        s.require_2fa_all ? '2FA zorunlu' : '2FA isteğe bağlı',
        s.login_alert_email ? 'Yeni cihaz uyarısı açık' : 'Giriş uyarısı kapalı'
      ].join(' · ');
      groupsHtml.push(`
      <div class="settings-group" id="settingsSecurityGroup">
        <div class="settings-group-title">${msIcon('shield', 16)} Gizlilik ve Güvenlik</div>
        <div class="setting-row" id="openAccountSecurityRow">
          ${ico('lock')}
          <div class="setting-info">
            <div class="setting-label">İki faktörlü doğrulama ve oturum güvenliği</div>
            <div class="setting-value">${my2faOn ? 'Aktif · ' + my2faMeth + ' · Kurtarma kodları, oturumlar ve giriş geçmişi' : 'Kapalı · TOTP uygulaması, passkey veya e-posta kodu ile hesabınızı koruyun'}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="changeMyPasswordRow">
          ${ico('key')}
          <div class="setting-info">
            <div class="setting-label">Şifre değiştir</div>
            <div class="setting-value">Hesap giriş şifrenizi güncelleyin</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        ${isAdm ? `
        <div class="setting-row" id="editSecurityPoliciesRow">
          ${ico('shield')}
          <div class="setting-info">
            <div class="setting-label">Hesap güvenlik politikaları</div>
            <div class="setting-value">${esc(polSummary)}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>` : ''}
        ${canSecurity ? `
        <div class="setting-row" id="editHttpsRow">
          ${ico('lock')}
          <div class="setting-info">
            <div class="setting-label">HTTPS</div>
            <div class="setting-value">${(() => {
              const parts = [location.protocol === 'https:' ? 'Bağlantı: HTTPS' : 'Bağlantı: HTTP'];
              if (s.https_enabled) parts.push('HTTPS URL');
              if (s.https_redirect) parts.push('Otomatik yönlendirme');
              if (s.https_hsts) parts.push('HSTS');
              if (!s.https_enabled && !s.https_redirect && !s.https_hsts) parts.push('Kapalı');
              return parts.join(' · ');
            })()}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="manageProtectedFilesRow">
          ${ico('shield')}
          <div class="setting-info">
            <div class="setting-label">Dosya ve URL koruması</div>
            <div class="setting-value">${s.protect_sensitive_files ? 'Aktif · ' + esc(pfList.join(', ')) : 'Kapalı · Yalnızca yöneticiye açık yolları seçin'}</div>
          </div>
          <label class="switch" title="Dosya korumasını aç/kapat"><input type="checkbox" data-toggle-setting="protect_sensitive_files" ${s.protect_sensitive_files ? 'checked' : ''}><span class="slider"></span></label>
        </div>` : ''}
      </div>`);
    }

    if (isAdm) {
      groupsHtml.push(`
      <div class="settings-group" id="settingsPermsGroup">
        <div class="settings-group-title">${msIcon('group', 16)} İzinler ve Yazarlar</div>
        <div class="setting-row" id="manageUsersRow">
          ${ico('group')}
          <div class="setting-info"><div class="setting-label">Yöneticiler ve yazarlar</div><div class="setting-value">Kullanıcı, şifre ve rol yönetimi</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="inviteAuthorRow">
          ${ico('person_add')}
          <div class="setting-info"><div class="setting-label">Yazar davet et</div><div class="setting-value">Davet bağlantısı oluştur, e-posta ile gönder ve bekleyen davetleri yönet</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="manageAuthorPermsRow">
          ${ico('tune')}
          <div class="setting-info"><div class="setting-label">Yazar izinleri</div><div class="setting-value">Yazar rolünün erişebileceği ayar gruplarını ve bölümleri seçin</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
      </div>`);
    }

    if (canComments) {
      groupsHtml.push(`
      <div class="settings-group">
        <div class="settings-group-title">${msIcon('comment', 16)} Yorumlar</div>
        <div class="setting-row" id="editCommentRulesRow">
          ${ico('group')}
          <div class="setting-info">
            <div class="setting-label">Yorum izinleri ve denetim</div>
            <div class="setting-value">${esc(getCommentWhoLabel(s.comment_who))} · Denetim: ${s.comment_moderation === 'always' ? 'Her zaman' : 'Kapalı'} · Bildirim: ${parseInt(s.comment_notify_email === undefined ? 1 : s.comment_notify_email, 10) ? 'Açık' : 'Kapalı'}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" data-edit-setting="comment_form_message">
          ${ico('comment')}
          <div class="setting-info"><div class="setting-label">Yorum formu mesajı</div><div class="setting-value">${esc(s.comment_form_message || 'Belirtilmedi')}</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="manageBlockedCommentersRow">
          ${ico('block')}
          <div class="setting-info"><div class="setting-label">Engellenen yorumcular</div><div class="setting-value">Kötü yorum yapan e-posta, IP ve isim kurallarını yönetin</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
      </div>`);
    }

    if (canUrls) {
      const canEditSlug = isAdm && !parseInt(b.is_primary, 10);
      const domCanonical = s.canonical_domain || '';
      const isLocalHostJs = /^(localhost|127\.0\.0\.1|0\.0\.0\.0|\[::1\]|192\.168\.|10\.)/i.test(location.hostname || '');
      const domScheme = (location.protocol === 'https:' || (!isLocalHostJs && (s.https_enabled || s.https_redirect))) ? 'https' : 'http';
      const blogAddressDisp = domCanonical
        ? `${domScheme}://${domCanonical}/`
        : ((state.baseUrl || location.origin).replace(/\/$/, '') + (parseInt(b.is_primary, 10) ? '/' : '/' + b.slug + '/'));

      groupsHtml.push(`
      <div class="settings-group">
        <div class="settings-group-title">${msIcon('link', 16)} Yayınlama, URL ve RSS</div>
        <div class="setting-row ${canEditSlug ? '' : 'setting-row-static'}" id="editBlogSlugRow">
          ${ico('open_in_new')}
          <div class="setting-info">
            <div class="setting-label">Blog Adresi</div>
            <div class="setting-value">${esc(blogAddressDisp)}</div>
          </div>
          ${canEditSlug ? `<span class="setting-action">${msIcon('edit', 16)}${msIcon('chevron_right', 18)}</span>` : ''}
        </div>
        <div class="setting-row" id="editBlogDomainRow">
          ${ico('public')}
          <div class="setting-info">
            <div class="setting-label">Alan adı (Domain / Subdomain)</div>
            <div class="setting-value">${esc(domCanonical || 'Varsayılan (mevcut alan adı)')}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="editPermalinksRow">
          ${ico('link')}
          <div class="setting-info">
            <div class="setting-label">Kalıcı bağlantılar</div>
            <div class="setting-value">Yayın: ${esc(getPermalinkPreviewLabel(s))} · Sayfa: ${esc(getPagePermalinkPreviewLabel(s))}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="editRssRow">
          ${ico('rss_feed')}
          <div class="setting-info">
            <div class="setting-label">RSS ve Site Feed'i</div>
            <div class="setting-value">${esc((s.rss_custom_path || '/rss') + ' · ' + (s.feed_mode === 'none' ? 'Kapalı' : (s.feed_mode === 'short' ? 'Özet' : 'Tam')) + ' · Tüm yayınlar')}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="syncRoutesRow">
          ${ico('sync')}
          <div class="setting-info">
            <div class="setting-label">Kalıcı bağlantıları ve SEO dosyalarını yenile</div>
            <div class="setting-value">Seçili kalıcı bağlantı yapısına göre URL köprülerini, sitemap.xml ve RSS dosyalarını senkronize et</div>
          </div>
          <span class="setting-action">${msIcon('sync', 16)}${msIcon('chevron_right', 18)}</span>
        </div>
      </div>`);
    }

    if (canMail) {
      const emailOptsSummary = [
        s.follow_by_email_enabled !== 0 ? 'Takip açık' : 'Takip kapalı',
        s.follow_double_optin ? 'Çift doğrulama açık' : 'Tek adım onay',
        s.auto_notify_subscribers !== 0 ? 'Otomatik bildirim açık' : 'Manuel bildirim'
      ].join(' · ');
      groupsHtml.push(`
      <div class="settings-group">
        <div class="settings-group-title">${msIcon('mail', 16)} E-posta ve Abonelik</div>
        <div class="setting-row" id="editSmtpRow">
          ${ico('send')}
          <div class="setting-info">
            <div class="setting-label">SMTP ve gönderim ayarları</div>
            <div class="setting-value">${s.mail_driver === 'mail' ? 'PHP mail' : (s.smtp_host ? `${esc(s.smtp_host)}:${esc(s.smtp_port || 587)} · ${esc((s.smtp_encryption || 'tls').toUpperCase())}` : 'Yapılandırılmadı')}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="editEmailOptionsRow">
          ${ico('tune')}
          <div class="setting-info">
            <div class="setting-label">Abonelik ve bildirim seçenekleri</div>
            <div class="setting-value">${esc(emailOptsSummary)}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="manageSubscribersRow">
          ${ico('group')}
          <div class="setting-info"><div class="setting-label">E-posta aboneleri</div><div class="setting-value">Abone listesi, profil ve toplu gönderim</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="manageMailHubRow">
          ${ico('inbox')}
          <div class="setting-info"><div class="setting-label">İletişim kutusu ve e-posta kayıtları</div><div class="setting-value">Ziyaretçi mesajları ve SMTP gönderim kayıtları</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
      </div>`);
    }

    if (canSeo) {
      groupsHtml.push(`
      <div class="settings-group">
        <div class="settings-group-title">${msIcon('search', 16)} SEO ve Bot Koruması</div>
        <div class="setting-row" id="editSeoMetaRow">
          ${ico('search')}
          <div class="setting-info">
            <div class="setting-label">Arama motoru ve meta açıklama</div>
            <div class="setting-value">${s.search_visible ? 'Arama motorlarına açık' : 'Arama motorlarına gizli'} · ${s.meta_description_enabled && s.meta_description ? esc(s.meta_description.slice(0, 70)) : 'Meta açıklama kapalı'}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" id="manageRedirectsRow">
          ${ico('link')}
          <div class="setting-info">
            <div class="setting-label">Özel 404 ve yönlendirmeler</div>
            <div class="setting-value">301 / 302 kuralları · 404: ${s.custom_404 ? 'Özel mesaj aktif' : 'Varsayılan'}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
        <div class="setting-row" data-edit-setting="custom_robots">
          ${ico('code')}
          <div class="setting-info">
            <div class="setting-label">robots.txt</div>
            <div class="setting-value">${s.custom_robots_enabled ? esc((s.custom_robots || 'Özel içerik').replace(/\n/g, ' · ').slice(0, 80)) : 'Varsayılan · /sitemap.xml otomatik aktiftir'}</div>
          </div>
          <label class="switch" title="Özel robots.txt aç/kapat"><input type="checkbox" data-toggle-setting="custom_robots_enabled" ${s.custom_robots_enabled ? 'checked' : ''}><span class="slider"></span></label>
        </div>
        <div class="setting-row" id="editLlmsRow">
          ${ico('menu_book')}
          <div class="setting-info">
            <div class="setting-label">llms.txt / lllm.txt</div>
            <div class="setting-value">${s.llms_txt_enabled !== 0 ? (s.llms_txt_mode === 'custom' ? 'Aktif · Özel içerik' : 'Aktif · Otomatik') : 'Kapalı'}</div>
          </div>
          <label class="switch" title="llms.txt aç/kapat"><input type="checkbox" data-toggle-setting="llms_txt_enabled" ${s.llms_txt_enabled !== 0 ? 'checked' : ''}><span class="slider"></span></label>
        </div>
        <div class="setting-row" id="editAiBotRow">
          ${ico('smart_toy')}
          <div class="setting-info">
            <div class="setting-label">Yapay Zeka bot koruması</div>
            <div class="setting-value">${s.ai_bot_block ? (s.ai_bot_block_mode === 'robots_only' ? 'Aktif · Yalnızca robots.txt + noai meta' : 'Aktif · Tam koruma · HTTP 403 + robots.txt') : 'Kapalı · GPTBot, ClaudeBot, CCBot ve 35+ AI tarayıcı'}</div>
          </div>
          <label class="switch" title="AI bot korumasını aç/kapat"><input type="checkbox" data-toggle-setting="ai_bot_block" ${s.ai_bot_block ? 'checked' : ''}><span class="slider"></span></label>
        </div>
      </div>`);
    }

    if (canManage) {
      groupsHtml.push(`
      <div class="settings-group">
        <div class="settings-group-title">${msIcon('widgets', 16)} Blogu Yönet</div>
        <div class="setting-row" id="importXmlRow">
          ${ico('upload')}
          <div class="setting-info"><div class="setting-label">İçeriği içe aktar</div><div class="setting-value">Blogger, WordPress, Substack, RSS/Atom, JSON, Markdown</div></div>
          <span class="setting-action">${msIcon('upload', 16)}${msIcon('chevron_right', 18)}</span>
        </div>
        <a class="setting-row" href="${apiUrl()}?action=export_blog_xml&blog_id=${state.blogId}">
          ${ico('download')}
          <div class="setting-info"><div class="setting-label">İçeriği yedekle</div><div class="setting-value">Blogger XML indir</div></div>
          <span class="setting-action">${msIcon('download', 16)}${msIcon('chevron_right', 18)}</span>
        </a>
        ${isAdm && !parseInt(b.is_primary, 10) ? `
        <div class="setting-row" id="deleteBlogRow">
          ${ico('delete')}
          <div class="setting-info"><div class="setting-label" style="color:var(--red);">Blogu sil</div></div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>` : ''}
      </div>`);
    }

    if (isAdm) {
      const uSt = state.updateStatus || {};
      const uRes = uSt.last_result || null;
      const uCfg = uSt.config || { repo: 'ismailsevik/blogger', branch: 'main', has_token: false };
      const curVer = uSt.current_version || '1.0.0';
      const curCommit = uSt.installed_commit_short ? ` · #${uSt.installed_commit_short}` : '';
      const hasUpd = !!(uRes && uRes.has_update);
      const latestVer = uRes && uRes.latest_version ? uRes.latest_version : curVer;
      const latestTag = uRes && uRes.latest_tag ? uRes.latest_tag : '';
      const latestSha = uRes && uRes.latest_commit_short ? `#${uRes.latest_commit_short}` : '';
      const statusBadge = hasUpd
        ? `<span class="upd-pill new">${msIcon('system_update', 13)} Yeni: v${esc(latestVer)}${latestSha ? ' ' + esc(latestSha) : ''}</span>`
        : (uSt.last_checked_at
          ? `<span class="upd-pill ok">${msIcon('check', 13)} Güncel</span>`
          : `<span class="upd-pill">Denetlenmedi</span>`);
      const checkedLabel = uSt.last_checked_at
        ? `Son denetim: ${new Date(uSt.last_checked_at).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' })}`
        : 'GitHub ile eşitlemek için denetleyin';
      const noteLine = hasUpd && uRes.release_notes
        ? `<div class="upd-note-snippet">${esc(String(uRes.release_notes).split('\n')[0].slice(0, 120))}</div>`
        : '';

      const updateGroupHtml = `
      <div class="settings-group ${hasUpd ? 'upd-group-highlight' : ''}" id="settingsUpdateGroup">
        <div class="settings-group-title">${msIcon('system_update', 16)} Sistem Güncellemesi</div>
        <div class="setting-row upd-main-row">
          ${ico('system_update')}
          <div class="setting-info">
            <div class="setting-label" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
              <span>Blogger v${esc(curVer)}${esc(curCommit)}</span>
              ${statusBadge}
            </div>
            <div class="setting-value">${esc(hasUpd ? (uRes.release_title || ('v' + latestVer + (latestTag ? ' (' + latestTag + ')' : ''))) : checkedLabel)}</div>
            ${noteLine}
          </div>
          <div class="upd-row-actions">
            <button type="button" class="btn-outline btn-sm" id="checkUpdatesBtn">${msIcon('sync', 15)} <span>Denetle</span></button>
            ${hasUpd ? `<button type="button" class="btn-orange btn-sm" id="applyUpdateBtn">${msIcon('system_update', 15)} <span>Şimdi Güncelle</span></button>` : ''}
          </div>
        </div>
        <div class="setting-row" id="updaterConfigRow">
          ${ico('code')}
          <div class="setting-info">
            <div class="setting-label">GitHub kaynağı ve geçmiş</div>
            <div class="setting-value">${esc(uCfg.repo)} · ${esc(uCfg.branch)}${uCfg.has_token ? ' · Token tanımlı' : ''}</div>
          </div>
          <span class="setting-action">${msIcon('chevron_right', 18)}</span>
        </div>
      </div>`;

      groupsHtml.push(updateGroupHtml);
    }

    ws.innerHTML = `
      <h2 style="margin:0 0 16px;font-weight:500;">Ayarlar</h2>
      ${!isAdm ? `<div class="card card-pad" style="margin-bottom:14px;background:#f8f9fa;color:var(--muted);font-size:13px;display:flex;align-items:center;gap:8px;">${msIcon('shield', 18)}<span><strong>Yazar</strong> hesabıyla oturum açtınız. Yalnızca yöneticinin erişime açtığı ayarları görebilirsiniz.</span></div>` : ''}
      ${groupsHtml.length > 0 ? groupsHtml.join('') : `<div class="card card-pad" style="text-align:center;color:var(--muted);padding:36px 20px;">Bu hesap için görüntülenebilir ayar bulunmuyor. Yetki almak için blog yöneticisine başvurun.</div>`}
    `;

    const bindClick = (id, fn) => {
      const el = document.getElementById(id);
      if (el) el.onclick = fn;
    };

    // Stop switch clicks from triggering parent row click
    ws.querySelectorAll('.setting-row .switch').forEach((sw) => {
      sw.addEventListener('click', (e) => e.stopPropagation());
    });

    // Bind toggles
    ws.querySelectorAll('[data-toggle-setting]').forEach((chk) => {
      chk.onchange = async () => {
        const key = chk.dataset.toggleSetting;
        try {
          const res = await apiPost('save_settings', { settings: { [key]: chk.checked ? 1 : 0 } });
          state.blog = res.blog;
          toast('Ayar kaydedildi.');
          renderSettingsSection();
        } catch (err) {
          chk.checked = !chk.checked;
          toast('Kaydetme hatası: ' + err.message);
        }
      };
    });

    // Edit JSON settings fields
    ws.querySelectorAll('[data-edit-setting]').forEach((row) => {
      row.onclick = () => {
        const key = row.dataset.editSetting;
        const cur = s[key] != null ? s[key] : '';
        const isLong = ['custom_robots', 'custom_404', 'meta_description'].includes(key);
        openModal({
          title: row.querySelector('.setting-label').textContent,
          bodyHtml: `<div class="field">${isLong ? `<textarea id="setEditVal" rows="5">${esc(cur)}</textarea>` : `<input type="text" id="setEditVal" value="${esc(cur)}">`}</div>`,
          footerHtml: `<button class="btn-outline" id="seCancel">İptal</button><button class="btn-orange" id="seSave">Kaydet</button>`
        });
        document.getElementById('seCancel').onclick = closeModal;
        document.getElementById('seSave').onclick = async () => {
          try {
            const val = document.getElementById('setEditVal').value;
            const res = await apiPost('save_settings', { settings: { [key]: val } });
            state.blog = res.blog;
            closeModal();
            toast('Ayar kaydedildi.');
            renderSettingsSection();
          } catch (err) { toast('Kaydetme hatası: ' + err.message); }
        };
      };
    });

    bindClick('editBlogInfoRow', openBlogInfoModal);
    bindClick('editFaviconRow', openFaviconModal);
    bindClick('editSearchVisibleRow', openSeoMetaModal);
    bindClick('editCommentRulesRow', openCommentRulesModal);
    bindClick('manageBlockedCommentersRow', () => {
      state.commentFilter = 'blocked';
      navigate('comments');
    });
    bindClick('importXmlRow', () => openImporterModal());

    const slugRow = document.getElementById('editBlogSlugRow');
    if (slugRow && isAdm && !parseInt(b.is_primary, 10)) {
      slugRow.onclick = () => {
        const cleanOrigin = (state.baseUrl || location.origin).replace(/\/$/, '');
        openModal({
          title: 'Blog Adresi Yolunu Düzenle',
          bodyHtml: `
            <div class="field">
              <label>Blog Yolu</label>
              <div style="display:flex;align-items:center;border:1px solid #dadce0;border-radius:6px;overflow:hidden;background:#fafafa;">
                <span style="padding:9px 10px;color:var(--muted);font-size:12.5px;white-space:nowrap;border-right:1px solid #eee;">${esc(cleanOrigin)}/</span>
                <input type="text" id="editSlugVal" value="${esc(b.slug)}" style="border:0;border-radius:0;background:#fff;">
              </div>
              <small style="color:var(--muted);display:block;margin-top:6px;">Yönetim paneli bu adresin sonuna <code>/admin</code> eklenerek açılır.</small>
            </div>
          `,
          footerHtml: `<button class="btn-outline" id="esCancel">İptal</button><button class="btn-orange" id="esSave">Kaydet</button>`
        });
        document.getElementById('esCancel').onclick = closeModal;
        document.getElementById('esSave').onclick = async () => {
          try {
            const res = await apiPost('save_settings', { slug: document.getElementById('editSlugVal').value.trim() });
            closeModal();
            if (res.slug_changed && res.admin_base) {
              location.href = res.admin_base + '/settings';
            } else {
              state.blog = res.blog;
              renderSettingsSection();
            }
          } catch (err) { toast('Hata: ' + err.message); }
        };
      };
    }

    bindClick('deleteBlogRow', async () => {
      if (!confirm('Bu blog ve tüm yayınları kalıcı olarak silinecek! Emin misiniz?')) return;
      await apiPost('delete_blog', {});
      location.href = (state.basePath || '') + '/admin/posts';
    });

    bindClick('manageUsersRow', openUsersModal);
    bindClick('inviteAuthorRow', openInviteAuthorModal);
    bindClick('manageAuthorPermsRow', openAuthorPermissionsModal);
    bindClick('openAccountSecurityRow', () => openSecurityModal('twofa'));
    bindClick('changeMyPasswordRow', openChangePasswordModal);
    bindClick('editSecurityPoliciesRow', openSecurityPoliciesModal);
    bindClick('editHttpsRow', openHttpsSettingsModal);
    bindClick('editReaderAccessRow', openReaderAccessModal);
    bindClick('manageProtectedFilesRow', openProtectedFilesModal);
    bindClick('editComingSoonRow', openComingSoonModal);
    bindClick('manageRedirectsRow', () => openRedirectsModal('redirects'));
    bindClick('editBlogDomainRow', openBlogDomainModal);
    bindClick('editPermalinksRow', () => openPermalinksModal('post'));
    bindClick('editRssRow', openRssModal);
    bindClick('syncRoutesRow', async () => {
      try {
        toast('Kalıcı bağlantılar ve SEO dosyaları yenileniyor...');
        const res = await apiPost('sync_routes', {});
        const cleanedTxt = res.cleaned > 0 ? ` · ${res.cleaned} eski bağlantı temizlendi` : '';
        toast(`Kalıcı bağlantılar ve SEO dosyaları yenilendi (${res.created || 0} yol)${cleanedTxt}.`);
      } catch (err) { toast('Hata: ' + err.message); }
    });
    bindClick('editSmtpRow', openSmtpModal);
    bindClick('editEmailOptionsRow', openEmailOptionsModal);
    bindClick('manageSubscribersRow', openSubscribersModal);
    bindClick('manageMailHubRow', () => openMailHubModal('inbox'));
    bindClick('editSeoMetaRow', openSeoMetaModal);
    bindClick('editLlmsRow', openLlmsModal);
    bindClick('editAiBotRow', openAiBotModal);
    bindClick('updaterConfigRow', openUpdaterConfigModal);
    const chkUpdBtn = document.getElementById('checkUpdatesBtn');
    if (chkUpdBtn) {
      chkUpdBtn.onclick = async (e) => {
        e.stopPropagation();
        chkUpdBtn.disabled = true;
        const origHtml = chkUpdBtn.innerHTML;
        chkUpdBtn.innerHTML = `${msIcon('sync', 15)} <span>Kontrol...</span>`;
        try {
          const res = await apiPost('check_updates', { force: 1 });
          state.updateStatus = res;
          renderUpdateNavBadge();
          const hasUpd = !!(res.last_result && res.last_result.has_update);
          toast(hasUpd
            ? `Yeni güncelleme bulundu: v${res.last_result.latest_version}`
            : `Sisteminiz güncel (v${res.current_version}).`);
          renderSettingsSection();
          const updGrp = document.getElementById('settingsUpdateGroup');
          if (updGrp) updGrp.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (err) {
          chkUpdBtn.disabled = false;
          chkUpdBtn.innerHTML = origHtml;
          toast('Güncelleme denetimi hatası: ' + err.message);
        }
      };
    }
    const appUpdBtn = document.getElementById('applyUpdateBtn');
    if (appUpdBtn) {
      appUpdBtn.onclick = (e) => {
        e.stopPropagation();
        openApplyUpdateModal(false);
      };
    }

    // Scroll to specific Settings group if navigated from Profile menu ("Hesap ve İzinler") or URL hash
    const targetId = state.pendingScrollTarget || (location.hash === '#permissions' ? 'settingsPermsGroup' : '');
    state.pendingScrollTarget = '';
    if (targetId) {
      const targetEl = document.getElementById(targetId) || document.getElementById('settingsSecurityGroup');
      if (targetEl) {
        setTimeout(() => {
          targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
          targetEl.classList.add('settings-group-focus');
          setTimeout(() => targetEl.classList.remove('settings-group-focus'), 2200);
        }, 40);
      }
    }
  }

  function openApplyUpdateModal(forceReinstall = false) {
    const st = state.updateStatus || {};
    const res = st.last_result || {};
    const caps = st.capabilities || {};
    const curVer = st.current_version || '1.0.0';
    const nextVer = res.latest_version || curVer;
    const nextSha = res.latest_commit_short ? ` (#${res.latest_commit_short})` : '';
    const notes = (res.release_notes || '').trim();
    const canRun = caps.can_http !== false && caps.can_zip !== false && caps.is_writable !== false;

    openModal({
      title: forceReinstall ? 'GitHub Üzerinden Yeniden Kur' : 'Yeni Sürüme Güncelle',
      bodyHtml: `
        <div class="sec-summary-bar active" style="margin-bottom:14px;">
          <span class="sec-row-ico ok">${msIcon('system_update', 18)}</span>
          <div style="flex:1;min-width:0;">
            <strong style="font-size:13.5px;display:block;">v${esc(curVer)} → v${esc(nextVer)}${esc(nextSha)}</strong>
            <span style="font-size:12px;color:var(--muted);">${esc(res.release_title || 'GitHub üzerinden son sürüm indirilecek')}</span>
          </div>
          ${res.release_url ? `<a class="btn-outline btn-sm" href="${esc(res.release_url)}" target="_blank" rel="noopener">${msIcon('open_in_new', 14)} GitHub</a>` : ''}
        </div>
        ${notes ? `<div class="upd-notes-box">${esc(notes).replace(/\n/g, '<br>')}</div>` : ''}
        <div class="upd-safe-box">
          ${msIcon('shield', 16)}
          <span><strong>Verileriniz korunur:</strong> <code>data/</code>, <code>uploads/</code>, veritabanı ve yerel ayarlarınız değiştirilmez; önceki yapılandırma otomatik yedeklenir.</span>
        </div>
        ${!canRun ? `<div class="upd-warn-box">${msIcon('report', 16)} <span>Sunucu gereksinimi eksik: ${!caps.can_zip ? 'PHP ZipArchive kapalı. ' : ''}${!caps.can_http ? 'cURL/fopen kapalı. ' : ''}${!caps.is_writable ? 'Kök dizin yazılabilir değil.' : ''}</span></div>` : ''}
        <div id="updProgressMsg" style="display:none;margin-top:10px;font-size:12.5px;color:var(--orange-text);font-weight:500;"></div>
      `,
      footerHtml: `
        <button class="btn-outline" id="updCancelBtn">İptal</button>
        <button class="btn-orange" id="updConfirmBtn" ${!canRun ? 'disabled' : ''}>${msIcon('system_update', 16)} Şimdi Güncelle</button>
      `
    });

    document.getElementById('updCancelBtn').onclick = closeModal;
    const confirmBtn = document.getElementById('updConfirmBtn');
    confirmBtn.onclick = async () => {
      confirmBtn.disabled = true;
      const cancelBtn = document.getElementById('updCancelBtn');
      if (cancelBtn) cancelBtn.disabled = true;
      const prog = document.getElementById('updProgressMsg');
      if (prog) {
        prog.style.display = 'block';
        prog.textContent = 'GitHub üzerinden paket indiriliyor ve dosyalar güncelleniyor, lütfen sayfayı kapatmayın...';
      }
      confirmBtn.innerHTML = `${msIcon('sync', 16)} Güncelleniyor...`;
      try {
        const out = await apiPost('apply_update', { force: forceReinstall ? 1 : 0 });
        toast(out.message || 'Güncelleme tamamlandı! Sayfa yenileniyor...');
        if (prog) {
          prog.style.color = 'var(--green)';
          prog.textContent = (out.message || 'Güncelleme tamamlandı!') + ' Sayfa yenileniyor...';
        }
        setTimeout(() => {
          location.href = adminBase() + '/settings?updated=' + Date.now();
        }, 1200);
      } catch (err) {
        confirmBtn.disabled = false;
        if (cancelBtn) cancelBtn.disabled = false;
        confirmBtn.innerHTML = `${msIcon('system_update', 16)} Şimdi Güncelle`;
        if (prog) {
          prog.style.color = 'var(--red)';
          prog.textContent = 'Güncelleme başarısız: ' + err.message;
        }
        toast('Güncelleme hatası: ' + err.message);
      }
    };
  }

  function openUpdaterConfigModal() {
    const st = state.updateStatus || {};
    const cfg = st.config || { repo: 'ismailsevik/blogger', branch: 'main', has_token: false, token_hint: '' };
    const caps = st.capabilities || {};
    const hist = Array.isArray(st.history) ? st.history : [];

    const capBadge = (ok, label) => `<span class="upd-pill ${ok ? 'ok' : ''}">${msIcon(ok ? 'check' : 'report', 13)} ${esc(label)}</span>`;
    const histHtml = hist.length ? `
      <div style="margin-top:14px;border-top:1px solid var(--border-light);padding-top:12px;">
        <div style="font-size:12px;font-weight:600;color:var(--muted);margin-bottom:8px;">Son Güncellemeler</div>
        ${hist.slice(0, 4).map((h) => `
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:12px;padding:5px 0;border-bottom:1px solid #f5f5f5;">
            <span><strong>v${esc(h.from_version)} → v${esc(h.to_version)}</strong>${h.commit ? ` <code>#${esc(h.commit)}</code>` : ''} · ${esc(h.updated_files || 0)} dosya</span>
            <span style="color:var(--muted);white-space:nowrap;">${h.at ? esc(new Date(h.at).toLocaleDateString('tr-TR')) : ''}</span>
          </div>
        `).join('')}
      </div>` : '';

    openModal({
      title: 'GitHub Güncelleme Kaynağı',
      bodyHtml: `
        <div class="upd-cap-row">
          ${capBadge(caps.can_http !== false, 'HTTP (' + (caps.http_driver || 'curl') + ')')}
          ${capBadge(caps.can_zip !== false, 'ZipArchive')}
          ${capBadge(caps.is_writable !== false, 'Yazma İzni')}
        </div>
        <div class="field">
          <label>GitHub Deposu</label>
          <input type="text" id="updRepoInput" value="${esc(cfg.repo)}" placeholder="kullanici/depo">
        </div>
        <div class="field">
          <label>Dal (Branch)</label>
          <input type="text" id="updBranchInput" value="${esc(cfg.branch)}" placeholder="main">
        </div>
        <div class="field" style="margin-bottom:6px;">
          <label>GitHub Token (Opsiyonel — Özel repo için)</label>
          <input type="password" id="updTokenInput" value="" placeholder="${cfg.has_token ? ('Kayıtlı: ' + esc(cfg.token_hint)) : 'ghp_... (Herkese açık depoda boş bırakın)'}">
          ${cfg.has_token ? `<label style="display:inline-flex;align-items:center;gap:6px;margin-top:6px;font-size:12px;color:var(--muted);cursor:pointer;"><input type="checkbox" id="updClearTokenChk"> Kayıtlı token'ı temizle</label>` : ''}
        </div>
        ${histHtml}
      `,
      footerHtml: `
        <button class="btn-outline" id="updForceSyncBtn" style="margin-right:auto;" title="Son sürümü zorla indir ve uygula">${msIcon('system_update', 15)} Zorla Güncelle</button>
        <button class="btn-outline" id="updCfgCancel">İptal</button>
        <button class="btn-orange" id="updCfgSave">${msIcon('check', 16)} Kaydet</button>
      `
    });

    document.getElementById('updCfgCancel').onclick = closeModal;
    document.getElementById('updForceSyncBtn').onclick = () => {
      closeModal();
      openApplyUpdateModal(true);
    };
    document.getElementById('updCfgSave').onclick = async () => {
      try {
        const payload = {
          repo: document.getElementById('updRepoInput').value.trim(),
          branch: document.getElementById('updBranchInput').value.trim(),
          token: document.getElementById('updTokenInput').value.trim(),
          clear_token: !!(document.getElementById('updClearTokenChk') && document.getElementById('updClearTokenChk').checked)
        };
        const res = await apiPost('save_updater_config', payload);
        state.updateStatus = res;
        closeModal();
        toast('GitHub güncelleme kaynağı kaydedildi.');
        renderSettingsSection();
      } catch (err) {
        toast('Kaydetme hatası: ' + err.message);
      }
    };
  }

  function openHttpsSettingsModal() {
    const s = state.blog.settings_arr || {};
    const onHttps = location.protocol === 'https:';
    const testHttpsUrl = 'https://' + location.host + location.pathname;
    openModal({
      title: 'HTTPS Ayarları',
      bodyHtml: `
        <div class="sec-summary-bar ${onHttps ? 'active' : ''}" style="margin-bottom:14px;">
          <span class="sec-row-ico ${onHttps ? 'ok' : ''}">${msIcon('lock', 18)}</span>
          <div style="flex:1;min-width:0;">
            <strong style="font-size:13.5px;display:block;">${onHttps ? 'Site şu an HTTPS ile çalışıyor' : 'Site şu an HTTP ile açık'}</strong>
            <span style="font-size:12px;color:var(--muted);">${onHttps ? 'Güvenli bağlantı aktif.' : 'Yönlendirmeyi açmadan önce sunucunuzda SSL sertifikasının etkin olduğundan emin olun.'}</span>
          </div>
          ${!onHttps ? `<a class="btn-outline btn-sm" href="${esc(testHttpsUrl)}" target="_blank" rel="noopener">${msIcon('open_in_new', 14)} Test Et</a>` : ''}
        </div>
        <div class="field" style="margin-bottom:10px;">
          <label class="choice-row">
            <input type="checkbox" id="httpsEnabledChk" ${s.https_enabled ? 'checked' : ''}>
            <span><strong>HTTPS bağlantıları kullan</strong><br><small style="color:var(--muted);">Site içi tam bağlantılar, RSS, sitemap ve gönderilen e-posta linkleri <code>https://</code> olarak oluşturulur.</small></span>
          </label>
          <label class="choice-row">
            <input type="checkbox" id="httpsRedirectChk" ${s.https_redirect ? 'checked' : ''}>
            <span><strong>HTTP isteklerini otomatik HTTPS adresine yönlendir</strong><br><small style="color:var(--muted);"><code>http://</code> ziyaretçileri kalıcı olarak <code>https://</code> sürümüne aktarılır.</small></span>
          </label>
          <label class="choice-row" style="margin-bottom:0!important;">
            <input type="checkbox" id="httpsHstsChk" ${s.https_hsts ? 'checked' : ''}>
            <span><strong>HSTS güvenlik başlığını etkinleştir</strong><br><small style="color:var(--muted);">Tarayıcılara siteye yalnızca HTTPS üzerinden bağlanmasını bildirir.</small></span>
          </label>
        </div>
        <p style="margin:0;font-size:12px;color:var(--muted);">Acil durumda yönlendirmeyi geçici atlamak için adres sonuna <code>?no_https_redirect=1</code> ekleyebilirsiniz.</p>
      `,
      footerHtml: `<button class="btn-outline" id="httpsCancel">İptal</button><button class="btn-orange" id="httpsSave">${msIcon('check', 16)} Kaydet</button>`
    });
    const enChk = document.getElementById('httpsEnabledChk');
    const rdChk = document.getElementById('httpsRedirectChk');
    rdChk.onchange = () => { if (rdChk.checked) enChk.checked = true; };
    document.getElementById('httpsCancel').onclick = closeModal;
    document.getElementById('httpsSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            https_enabled: enChk.checked ? 1 : 0,
            https_redirect: rdChk.checked ? 1 : 0,
            https_hsts: document.getElementById('httpsHstsChk').checked ? 1 : 0
          }
        });
        state.blog = res.blog;
        if (res.base_url) state.baseUrl = res.base_url;
        closeModal();
        toast('HTTPS ayarları kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openSecurityPoliciesModal() {
    const s = state.blog.settings_arr || {};
    openModal({
      title: 'Hesap Güvenlik Politikaları',
      bodyHtml: `
        <div class="field" style="margin-bottom:0;">
          <label class="choice-row">
            <input type="checkbox" id="spReq2fa" ${s.require_2fa_all ? 'checked' : ''}>
            <span><strong>Tüm yöneticiler ve yazarlar için 2FA zorunlu olsun</strong><br><small style="color:var(--muted);">2FA etkinleştirmemiş ekip üyelerine panelde kurulum uyarısı gösterilir.</small></span>
          </label>
          <label class="choice-row">
            <input type="checkbox" id="spLoginAlert" ${s.login_alert_email ? 'checked' : ''}>
            <span><strong>Yeni cihaz veya IP girişinde e-posta uyarısı gönder</strong><br><small style="color:var(--muted);">SMTP yapılandırılmışsa tanınmayan cihazdan yapılan girişlerde kullanıcıya bildirim gönderilir.</small></span>
          </label>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="spPolCancel">İptal</button><button class="btn-orange" id="spPolSave">Kaydet</button>`
    });
    document.getElementById('spPolCancel').onclick = closeModal;
    document.getElementById('spPolSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            require_2fa_all: document.getElementById('spReq2fa').checked ? 1 : 0,
            login_alert_email: document.getElementById('spLoginAlert').checked ? 1 : 0
          }
        });
        state.blog = res.blog;
        closeModal();
        renderTwofaPolicyBanner();
        toast('Güvenlik politikaları kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  const b64UrlToBuf = (b64) => {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const bin = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    const out = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  };
  const bufToB64Url = (buf) => {
    const bytes = new Uint8Array(buf);
    let bin = '';
    for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  };

  async function openSecurityModal(initialTab = 'twofa', freshRecoveryCodes = null) {
    openModal({
      title: 'Güvenlik ve 2FA',
      wide: true,
      bodyHtml: '<div class="loading-state">Yükleniyor...</div>',
      footerHtml: `<button type="button" class="btn-outline" id="secClose">Kapat</button>`
    });
    document.getElementById('secClose').onclick = closeModal;

    try {
      const data = await apiGet('security_overview');
      const tf = data.twofa || {};
      const passkeys = data.passkeys || [];
      const sessions = data.sessions || [];
      const devices = data.trusted_devices || [];
      const history = data.login_history || [];
      if (state.user) {
        state.user.totp_enabled = tf.enabled ? 1 : 0;
        state.user.totp_method = tf.method || '';
      }
      renderTwofaPolicyBanner();

      const tab = ['twofa', 'sessions', 'history'].includes(initialTab) ? initialTab : 'twofa';
      const is2faOn = !!parseInt(tf.enabled || 0, 10);
      const isTotpActive = is2faOn && tf.method !== 'email';
      const isEmailActive = is2faOn && tf.method === 'email';
      const hasAnyProtection = is2faOn || passkeys.length > 0;

      const recoveryBannerHtml = (Array.isArray(freshRecoveryCodes) && freshRecoveryCodes.length) ? `
        <div class="sec-recovery-box">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
            <strong style="font-size:13px;">Kurtarma Kodlarınızı Kaydedin</strong>
            <div style="display:flex;gap:6px;">
              <button type="button" class="btn-outline btn-sm" id="secCopyCodesBtn">${msIcon('content_copy', 14)} Kopyala</button>
              <button type="button" class="btn-outline btn-sm" id="secDlCodesBtn">${msIcon('download', 14)} TXT</button>
            </div>
          </div>
          <div class="sec-codes-grid">
            ${freshRecoveryCodes.map((c) => `<span class="sec-code-pill">${esc(c)}</span>`).join('')}
          </div>
        </div>` : '';

      const passkeyListHtml = passkeys.length ? `
        <div class="sec-sub-list">
          ${passkeys.map((pk) => `
            <div class="sec-sub-item">
              <div>
                <strong>${esc(pk.label || 'Passkey')}</strong>
                <span style="color:var(--muted);margin-left:6px;">${esc(pk.alg)} · ${esc(pk.last_used_formatted)}</span>
              </div>
              <button type="button" class="icon-btn sm danger" data-pk-del="${pk.id}" title="Passkey kaldır">${msIcon('delete', 16)}</button>
            </div>
          `).join('')}
        </div>` : '';

      const twofaTabHtml = `
        ${recoveryBannerHtml}
        <div class="sec-summary-bar ${hasAnyProtection ? 'active' : ''}">
          <span class="sec-row-ico ${hasAnyProtection ? 'ok' : ''}">${msIcon(hasAnyProtection ? 'shield' : 'lock', 20)}</span>
          <div class="sec-row-info">
            <div class="sec-row-title">${hasAnyProtection ? 'Ek Güvenlik Koruması Aktif' : 'Yalnızca Şifre ile Korunuyor'}</div>
            <div class="sec-row-sub">${
              [
                passkeys.length ? `${passkeys.length} Passkey` : null,
                isTotpActive ? 'TOTP Uygulaması' : (isEmailActive ? 'E-posta Kodu' : null)
              ].filter(Boolean).join(' · ') || 'Aşağıdan Passkey veya 2FA yöntemlerinden birini ekleyin'
            }</div>
          </div>
        </div>

        <div class="sec-row-list">
          <div class="sec-row">
            <span class="sec-row-ico ${passkeys.length ? 'ok' : ''}">${msIcon('key', 18)}</span>
            <div class="sec-row-info">
              <div class="sec-row-title">Passkey ${passkeys.length ? `<span class="sec-pill-ok">${passkeys.length} kayıtlı</span>` : '<span class="sec-pill-off">Kapalı</span>'}</div>
              <div class="sec-row-sub">Parmak izi, Face ID, ekran kilidi veya donanım anahtarı ile şifresiz giriş</div>
            </div>
            <div class="sec-row-act">
              <button type="button" class="btn-orange btn-sm" id="secAddPasskeyBtn">${msIcon('add', 15)} Ekle</button>
            </div>
          </div>
          ${passkeyListHtml}

          <div class="sec-row">
            <span class="sec-row-ico ${isTotpActive ? 'ok' : ''}">${msIcon('shield', 18)}</span>
            <div class="sec-row-info">
              <div class="sec-row-title">Kimlik Doğrulayıcı Uygulama ${isTotpActive ? '<span class="sec-pill-ok">Aktif</span>' : '<span class="sec-pill-off">Kapalı</span>'}</div>
              <div class="sec-row-sub">Google Authenticator, Authy veya 1Password ile çevrimdışı 6 haneli kod</div>
            </div>
            <div class="sec-row-act">
              ${isTotpActive ? '' : `<button type="button" class="btn-outline btn-sm" id="secStartTotpBtn">${is2faOn ? 'Geç' : 'Kur'}</button>`}
            </div>
          </div>
          <div id="secTotpPanel" class="sec-inline-panel" style="display:none;"></div>

          <div class="sec-row">
            <span class="sec-row-ico ${isEmailActive ? 'ok' : ''}">${msIcon('mail', 18)}</span>
            <div class="sec-row-info">
              <div class="sec-row-title">E-posta Doğrulama Kodu ${isEmailActive ? '<span class="sec-pill-ok">Aktif</span>' : '<span class="sec-pill-off">Kapalı</span>'}</div>
              <div class="sec-row-sub">${tf.smtp_configured ? esc(state.user ? state.user.email : '') + ' adresine tek kullanımlık 6 haneli kod' : 'SMTP yapılandırması gerekiyor'}</div>
            </div>
            <div class="sec-row-act">
              ${isEmailActive ? '' : `<button type="button" class="btn-outline btn-sm" id="secStartEmailBtn">${is2faOn ? 'Geç' : 'Kur'}</button>`}
            </div>
          </div>
          <div id="secEmailPanel" class="sec-inline-panel" style="display:none;"></div>
        </div>

        ${is2faOn ? `
        <div class="sec-row-list" style="margin-bottom:0;">
          <div class="sec-row">
            <span class="sec-row-ico">${msIcon('history', 18)}</span>
            <div class="sec-row-info">
              <div class="sec-row-title">Kurtarma Kodları</div>
              <div class="sec-row-sub">Kalan tek kullanımlık kod: <strong>${tf.recovery_remaining || 0} / 8</strong></div>
            </div>
            <div class="sec-row-act">
              <button type="button" class="btn-outline btn-sm" id="secToggleRegenBtn">Yenile</button>
            </div>
          </div>
          <div id="secRegenPanel" class="sec-inline-panel" style="display:none;">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <input type="password" id="secRegenPass" placeholder="Mevcut şifreniz" style="flex:1;min-width:170px;padding:7px 10px;border:1px solid #dadce0;border-radius:6px;font-size:13px;">
              <button type="button" class="btn-orange btn-sm" id="secRegenBtn">Yeni 8 Kod Üret</button>
            </div>
          </div>

          <div class="sec-row">
            <span class="sec-row-ico" style="background:#fce8e6;color:#c5221f;">${msIcon('lock', 18)}</span>
            <div class="sec-row-info">
              <div class="sec-row-title" style="color:#c5221f;">2FA Korumasını Kapat</div>
              <div class="sec-row-sub">Kurtarma kodları ve güvenilen cihazlar temizlenir</div>
            </div>
            <div class="sec-row-act">
              <button type="button" class="btn-outline btn-sm" id="secToggleDisableBtn" style="color:#c5221f;border-color:#f6aea9;">Kapat</button>
            </div>
          </div>
          <div id="secDisablePanel" class="sec-inline-panel" style="display:none;">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <input type="password" id="secDisablePass" placeholder="Onay için mevcut şifreniz" style="flex:1;min-width:170px;padding:7px 10px;border:1px solid #dadce0;border-radius:6px;font-size:13px;">
              <button type="button" class="btn-danger btn-sm" id="secDisableBtn">2FA'yı Kapat</button>
            </div>
          </div>
        </div>` : ''}
      `;

      const otherSessionCount = sessions.filter((x) => !parseInt(x.is_current, 10)).length;
      const sessionsTabHtml = `
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;">
          <strong style="font-size:13px;">Aktif Oturumlar · ${sessions.length}</strong>
          ${otherSessionCount > 0 ? `<button type="button" class="btn-outline btn-sm" id="secRevokeOthersBtn">Diğerlerini Kapat</button>` : ''}
        </div>
        <div class="sec-row-list">
          ${sessions.length === 0 ? '<div class="sec-row"><span class="sec-row-sub">Kayıtlı oturum yok.</span></div>' : sessions.map((sr) => `
            <div class="sec-row">
              <div class="sec-row-info">
                <div class="sec-row-title">${esc(sr.device_label || 'Tarayıcı')} ${parseInt(sr.is_current, 10) ? '<span class="sec-pill-ok">Bu Cihaz</span>' : ''}</div>
                <div class="sec-row-sub">IP: ${esc(sr.ip_address)} · ${esc(sr.last_seen_formatted)}</div>
              </div>
              ${!parseInt(sr.is_current, 10) ? `<button type="button" class="icon-btn sm danger" data-rev-sess="${sr.id}" title="Oturumu kapat">${msIcon('close', 16)}</button>` : ''}
            </div>
          `).join('')}
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;">
          <strong style="font-size:13px;">Güvenilen Cihazlar · ${devices.length}</strong>
          ${devices.length > 0 ? `<button type="button" class="btn-outline btn-sm" id="secRevokeAllDevBtn">Tümünü Kaldır</button>` : ''}
        </div>
        <div class="sec-row-list" style="margin-bottom:0;">
          ${devices.length === 0 ? '<div class="sec-row"><span class="sec-row-sub">Henüz güvenilen cihaz kaydedilmedi.</span></div>' : devices.map((dr) => `
            <div class="sec-row">
              <div class="sec-row-info">
                <div class="sec-row-title">${esc(dr.device_label || 'Cihaz')} ${parseInt(dr.is_current, 10) ? '<span class="sec-pill-ok">Bu Tarayıcı</span>' : ''}</div>
                <div class="sec-row-sub">IP: ${esc(dr.ip_address)} · Bitiş: ${esc(dr.expires_formatted)}</div>
              </div>
              <button type="button" class="icon-btn sm danger" data-rev-dev="${dr.id}" title="Cihazı kaldır">${msIcon('delete', 16)}</button>
            </div>
          `).join('')}
        </div>
      `;

      const statusLabels = {
        success: { text: 'Başarılı', style: 'background:#e6f4ea;color:#137333' },
        failed_password: { text: 'Hatalı Şifre', style: 'background:#fce8e6;color:#c5221f' },
        failed_2fa: { text: 'Hatalı Doğrulama', style: 'background:#fef7e0;color:#b06000' }
      };
      const methodLabels = {
        password: 'Şifre',
        totp: 'TOTP',
        email_otp: 'E-posta Kodu',
        recovery_code: 'Kurtarma Kodu',
        trusted_device: 'Güvenilen Cihaz',
        passkey: 'Passkey'
      };
      const historyTabHtml = history.length === 0
        ? '<p style="color:var(--muted);text-align:center;padding:24px;margin:0;">Henüz giriş geçmişi yok.</p>'
        : `<div class="sec-row-list" style="max-height:360px;overflow-y:auto;margin-bottom:0;">${history.map((hr) => {
            const st = statusLabels[hr.status] || { text: hr.status, style: 'background:#f1f3f4;color:#5f6368' };
            const mt = methodLabels[hr.method] || hr.method || '';
            return `
              <div class="sec-row">
                <div class="sec-row-info">
                  <div class="sec-row-title"><span class="chip-label" style="${st.style};">${esc(st.text)}</span> ${esc(hr.device_label || 'Tarayıcı')}</div>
                  <div class="sec-row-sub">${mt ? esc(mt) + ' · ' : ''}IP: ${esc(hr.ip_address)} · ${esc(hr.time_formatted)}</div>
                </div>
              </div>
            `;
          }).join('')}</div>`;

      modalBody.innerHTML = `
        <div class="tab-bar">
          <button type="button" class="tab-btn ${tab === 'twofa' ? 'active' : ''}" id="secTabTwofa">${msIcon('shield', 15)} Doğrulama</button>
          <button type="button" class="tab-btn ${tab === 'sessions' ? 'active' : ''}" id="secTabSessions">${msIcon('desktop', 15)} Oturumlar · ${sessions.length}</button>
          <button type="button" class="tab-btn ${tab === 'history' ? 'active' : ''}" id="secTabHistory">${msIcon('history', 15)} Geçmiş</button>
        </div>
        <div id="secPaneTwofa" style="display:${tab === 'twofa' ? 'block' : 'none'};">${twofaTabHtml}</div>
        <div id="secPaneSessions" style="display:${tab === 'sessions' ? 'block' : 'none'};">${sessionsTabHtml}</div>
        <div id="secPaneHistory" style="display:${tab === 'history' ? 'block' : 'none'};">${historyTabHtml}</div>
      `;

      const tabs = { twofa: ['secTabTwofa', 'secPaneTwofa'], sessions: ['secTabSessions', 'secPaneSessions'], history: ['secTabHistory', 'secPaneHistory'] };
      const switchSecTab = (k) => {
        Object.entries(tabs).forEach(([tk, [bid, pid]]) => {
          const b = document.getElementById(bid);
          const p = document.getElementById(pid);
          if (b) b.classList.toggle('active', tk === k);
          if (p) p.style.display = tk === k ? 'block' : 'none';
        });
      };
      document.getElementById('secTabTwofa').onclick = () => switchSecTab('twofa');
      document.getElementById('secTabSessions').onclick = () => switchSecTab('sessions');
      document.getElementById('secTabHistory').onclick = () => switchSecTab('history');

      if (freshRecoveryCodes && freshRecoveryCodes.length) {
        const codesText = `Blogger 2FA Kurtarma Kodları — ${state.user ? state.user.email : ''}\n${'='.repeat(42)}\n` + freshRecoveryCodes.join('\n') + '\n';
        document.getElementById('secCopyCodesBtn').onclick = async () => {
          try { await navigator.clipboard.writeText(codesText); toast('Kurtarma kodları kopyalandı.'); }
          catch (_) { prompt('Kurtarma kodları:', freshRecoveryCodes.join(', ')); }
        };
        document.getElementById('secDlCodesBtn').onclick = () => {
          const blob = new Blob([codesText], { type: 'text/plain;charset=utf-8' });
          const a = document.createElement('a');
          a.href = URL.createObjectURL(blob);
          a.download = 'blogger-2fa-kurtarma-kodlari.txt';
          a.click();
          URL.revokeObjectURL(a.href);
        };
      }

      // Passkey registration
      const addPkBtn = document.getElementById('secAddPasskeyBtn');
      if (addPkBtn) {
        addPkBtn.onclick = async () => {
          if (!window.PublicKeyCredential || !navigator.credentials || !window.isSecureContext) {
            toast('Passkey eklemek için HTTPS veya localhost bağlantısı gereklidir.');
            return;
          }
          addPkBtn.disabled = true;
          try {
            const opt = await apiPost('passkey_register_options', {});
            const pubKey = {
              challenge: b64UrlToBuf(opt.challenge),
              rp: opt.rp,
              user: {
                id: b64UrlToBuf(opt.user.id),
                name: opt.user.name,
                displayName: opt.user.displayName
              },
              pubKeyCredParams: opt.pubKeyCredParams,
              authenticatorSelection: opt.authenticatorSelection,
              timeout: opt.timeout || 60000,
              attestation: opt.attestation || 'none',
              excludeCredentials: (opt.excludeCredentials || []).map((c) => ({
                type: 'public-key',
                id: b64UrlToBuf(c.id)
              }))
            };
            const cred = await navigator.credentials.create({ publicKey: pubKey });
            if (!cred || !cred.response) throw new Error('Passkey oluşturma iptal edildi.');
            const transports = typeof cred.response.getTransports === 'function' ? cred.response.getTransports() : [];
            let customLabel = '';
            try {
              customLabel = (prompt('Bu Passkey için kısa bir ad yazın — boş bırakabilirsiniz:', '') || '').trim();
            } catch (_) {}
            await apiPost('passkey_register_verify', {
              clientDataJSON: bufToB64Url(cred.response.clientDataJSON),
              attestationObject: bufToB64Url(cred.response.attestationObject),
              label: customLabel,
              transports
            });
            toast('Passkey başarıyla eklendi!');
            if (state.section === 'settings') renderSettingsSection();
            openSecurityModal('twofa');
          } catch (err) {
            let msg = (err && err.message) ? err.message : 'Passkey eklenemedi.';
            if (err && err.name === 'NotAllowedError') {
              msg = 'Passkey ekleme işlemi iptal edildi veya zaman aşımına uğradı.';
            } else if (err && err.name === 'InvalidStateError') {
              msg = 'Bu cihazda bu hesap için zaten kayıtlı bir Passkey bulunuyor.';
            } else if (err && err.name === 'SecurityError') {
              msg = 'Passkey yalnızca HTTPS alan adlarında veya localhost üzerinde çalışır.';
            }
            toast(msg);
          } finally {
            addPkBtn.disabled = false;
          }
        };
      }

      modalBody.querySelectorAll('[data-pk-del]').forEach((b) => {
        b.onclick = async () => {
          if (!confirm('Bu Passkey kaldırılsın mı?')) return;
          await apiPost('passkey_delete', { id: parseInt(b.dataset.pkDel, 10) });
          toast('Passkey kaldırıldı.');
          openSecurityModal('twofa');
        };
      });

      // TOTP inline setup
      const startTotpBtn = document.getElementById('secStartTotpBtn');
      const totpPanel = document.getElementById('secTotpPanel');
      if (startTotpBtn && totpPanel) {
        startTotpBtn.onclick = async () => {
          startTotpBtn.disabled = true;
          try {
            const r = await apiPost('twofa_begin_totp', {});
            totpPanel.style.display = 'block';
            totpPanel.innerHTML = `
              <div class="sec-qr-layout">
                <div class="sec-qr-wrap">${r.qr_svg}</div>
                <div style="flex:1;min-width:210px;">
                  <div style="font-size:12.5px;color:var(--muted);margin-bottom:6px;">QR kodu tarayın veya anahtarı girin:</div>
                  <div class="sec-secret-box">
                    <code>${esc(r.secret_formatted)}</code>
                    <button type="button" class="btn-outline btn-sm" id="secCopySecretBtn">${msIcon('content_copy', 14)} Kopyala</button>
                  </div>
                  <div style="display:flex;gap:8px;align-items:center;margin-top:10px;flex-wrap:wrap;">
                    <input type="text" id="secTotpVerifyInput" inputmode="numeric" maxlength="6" placeholder="000000" style="width:130px;padding:7px 10px;border:1px solid #dadce0;border-radius:6px;font-family:'Roboto Mono',Consolas,monospace;font-size:17px;letter-spacing:4px;text-align:center;">
                    <button type="button" class="btn-orange btn-sm" id="secConfirmTotpBtn">${msIcon('check', 15)} Etkinleştir</button>
                  </div>
                </div>
              </div>
            `;
            document.getElementById('secCopySecretBtn').onclick = async () => {
              try { await navigator.clipboard.writeText(r.secret); toast('Gizli anahtar kopyalandı.'); }
              catch (_) { prompt('Gizli anahtar:', r.secret); }
            };
            const vInp = document.getElementById('secTotpVerifyInput');
            vInp.focus();
            document.getElementById('secConfirmTotpBtn').onclick = async () => {
              try {
                const res = await apiPost('twofa_confirm_totp', { code: vInp.value.trim() });
                toast('TOTP 2FA etkinleştirildi!');
                if (state.section === 'settings') renderSettingsSection();
                openSecurityModal('twofa', res.recovery_codes || []);
              } catch (err) { toast(err.message); }
            };
          } catch (err) {
            toast(err.message);
          } finally {
            startTotpBtn.disabled = false;
          }
        };
      }

      // Email OTP inline setup
      const startEmailBtn = document.getElementById('secStartEmailBtn');
      const emailPanel = document.getElementById('secEmailPanel');
      if (startEmailBtn && emailPanel) {
        startEmailBtn.onclick = async () => {
          startEmailBtn.disabled = true;
          try {
            const r = await apiPost('twofa_begin_email', {});
            toast(r.message || 'Doğrulama kodu gönderildi.');
            emailPanel.style.display = 'block';
            emailPanel.innerHTML = `
              <div style="font-size:12.5px;color:var(--muted);margin-bottom:8px;">${esc(r.message || '6 haneli doğrulama kodunu girin:')}</div>
              <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="text" id="secEmailVerifyInput" inputmode="numeric" maxlength="6" placeholder="000000" style="width:130px;padding:7px 10px;border:1px solid #dadce0;border-radius:6px;font-family:'Roboto Mono',Consolas,monospace;font-size:17px;letter-spacing:4px;text-align:center;">
                <button type="button" class="btn-orange btn-sm" id="secConfirmEmailBtn">${msIcon('check', 15)} Etkinleştir</button>
              </div>
            `;
            const eInp = document.getElementById('secEmailVerifyInput');
            eInp.focus();
            document.getElementById('secConfirmEmailBtn').onclick = async () => {
              try {
                const res = await apiPost('twofa_confirm_email', { code: eInp.value.trim() });
                toast('E-posta ile 2FA etkinleştirildi!');
                if (state.section === 'settings') renderSettingsSection();
                openSecurityModal('twofa', res.recovery_codes || []);
              } catch (err) { toast(err.message); }
            };
          } catch (err) {
            toast(err.message);
          } finally {
            startEmailBtn.disabled = false;
          }
        };
      }

      // Expandable Recovery & Disable panels
      const togRegen = document.getElementById('secToggleRegenBtn');
      const regenPanel = document.getElementById('secRegenPanel');
      if (togRegen && regenPanel) {
        togRegen.onclick = () => {
          regenPanel.style.display = regenPanel.style.display === 'none' ? 'block' : 'none';
          if (regenPanel.style.display === 'block') document.getElementById('secRegenPass').focus();
        };
      }
      const togDis = document.getElementById('secToggleDisableBtn');
      const disPanel = document.getElementById('secDisablePanel');
      if (togDis && disPanel) {
        togDis.onclick = () => {
          disPanel.style.display = disPanel.style.display === 'none' ? 'block' : 'none';
          if (disPanel.style.display === 'block') document.getElementById('secDisablePass').focus();
        };
      }

      const regenBtn = document.getElementById('secRegenBtn');
      if (regenBtn) {
        regenBtn.onclick = async () => {
          const pw = document.getElementById('secRegenPass').value;
          if (!pw) { toast('Lütfen mevcut şifrenizi girin.'); return; }
          try {
            const res = await apiPost('twofa_regen_recovery', { password: pw });
            toast('Yeni kurtarma kodları oluşturuldu.');
            openSecurityModal('twofa', res.recovery_codes || []);
          } catch (err) { toast(err.message); }
        };
      }

      const disableBtn = document.getElementById('secDisableBtn');
      if (disableBtn) {
        disableBtn.onclick = async () => {
          const pw = document.getElementById('secDisablePass').value;
          if (!pw) { toast('Lütfen onay için mevcut şifrenizi girin.'); return; }
          if (!confirm('İki faktörlü doğrulama kapatılsın mı?')) return;
          try {
            await apiPost('twofa_disable', { password: pw });
            toast('İki faktörlü doğrulama kapatıldı.');
            if (state.section === 'settings') renderSettingsSection();
            openSecurityModal('twofa');
          } catch (err) { toast(err.message); }
        };
      }

      const revOthers = document.getElementById('secRevokeOthersBtn');
      if (revOthers) {
        revOthers.onclick = async () => {
          if (!confirm('Bu cihaz dışındaki tüm aktif oturumlar kapatılsın mı?')) return;
          try {
            const r = await apiPost('revoke_other_sessions', {});
            toast(`${r.revoked || 0} oturum sonlandırıldı.`);
            openSecurityModal('sessions');
          } catch (err) { toast(err.message); }
        };
      }
      modalBody.querySelectorAll('[data-rev-sess]').forEach((b) => {
        b.onclick = async () => {
          await apiPost('revoke_session', { id: parseInt(b.dataset.revSess, 10) });
          toast('Oturum sonlandırıldı.');
          openSecurityModal('sessions');
        };
      });
      modalBody.querySelectorAll('[data-rev-dev]').forEach((b) => {
        b.onclick = async () => {
          await apiPost('revoke_trusted_device', { id: parseInt(b.dataset.revDev, 10) });
          toast('Güvenilen cihaz kaldırıldı.');
          openSecurityModal('sessions');
        };
      });
      const revAllDev = document.getElementById('secRevokeAllDevBtn');
      if (revAllDev) {
        revAllDev.onclick = async () => {
          if (!confirm('Tüm güvenilen cihazlar kaldırılsın mı?')) return;
          await apiPost('revoke_all_trusted_devices', {});
          toast('Tüm güvenilen cihazlar kaldırıldı.');
          openSecurityModal('sessions');
        };
      }
    } catch (err) {
      modalBody.innerHTML = `<div style="color:var(--red);padding:12px;">${esc(err.message)}</div>`;
    }
  }

  function openBlogInfoModal() {
    const b = state.blog;
    openModal({
      title: 'Blog Bilgileri',
      bodyHtml: `
        <div class="field">
          <label>Başlık</label>
          <input type="text" id="biTitle" value="${esc(b.title || '')}" required>
        </div>
        <div class="field" style="margin-bottom:0;">
          <label>Açıklama</label>
          <textarea id="biDesc" rows="3" placeholder="Blog açıklaması...">${esc(b.description || '')}</textarea>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="biCancel">İptal</button><button class="btn-orange" id="biSave">Kaydet</button>`
    });
    document.getElementById('biCancel').onclick = closeModal;
    document.getElementById('biSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          title: document.getElementById('biTitle').value.trim(),
          description: document.getElementById('biDesc').value.trim()
        });
        state.blog = res.blog;
        document.getElementById('currentBlogTitle').textContent = state.blog.title;
        closeModal();
        toast('Blog bilgileri kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  async function openInviteAuthorModal(lastCreated = null) {
    try {
      const data = await apiGet('list_invitations');
      const invs = data.invitations || [];
      const smtpOk = !!data.smtp_configured;
      openModal({
        title: 'Yazar Davet Et',
        wide: true,
        bodyHtml: `
          ${lastCreated ? `
          <div style="background:#e6f4ea;border:1px solid #ceead6;color:#137333;padding:12px 14px;border-radius:8px;margin-bottom:14px;">
            <div style="font-weight:600;margin-bottom:4px;">${esc(lastCreated.email)} için davet bağlantısı oluşturuldu</div>
            <div style="font-size:12.5px;margin-bottom:8px;">${lastCreated.mail_sent ? 'Davet e-postası gönderildi. Dilerseniz aşağıdaki bağlantıyı da paylaşabilirsiniz.' : 'SMTP yapılandırılmadığı için e-posta gönderilemedi. Aşağıdaki davet bağlantısını kopyalayıp paylaşın.'}</div>
            <div style="display:flex;gap:6px;">
              <input type="text" id="invLastUrl" value="${esc(lastCreated.invite_url)}" readonly style="flex:1;padding:6px 9px;font-size:12px;border:1px solid #a8dab5;border-radius:6px;background:#fff;">
              <button type="button" class="btn-orange btn-sm" id="invCopyLastBtn">${msIcon('content_copy', 15)} Kopyala</button>
            </div>
          </div>` : ''}
          <div class="profile-section-box" style="margin-bottom:16px;">
            <div class="profile-section-head">${msIcon('person_add', 16)} <span>Yeni Davet Gönder</span></div>
            <div class="profile-section-body">
              <div class="color-grid">
                <div class="field">
                  <label>E-posta Adresi</label>
                  <input type="email" id="invEmail" placeholder="yazar@ornek.com" required>
                </div>
                <div class="field">
                  <label>Yetki Rolü</label>
                  <select id="invRole">
                    <option value="author">Yazar</option>
                    <option value="admin">Yönetici</option>
                  </select>
                </div>
              </div>
              <div class="field" style="margin-bottom:10px;">
                <label>Davet Notu — İsteğe bağlı</label>
                <input type="text" id="invMsg" placeholder="Blogumuza yazar olarak katılmanızı bekliyoruz...">
              </div>
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                <small style="color:var(--muted);">${smtpOk ? 'SMTP aktif · Davet e-postası otomatik gönderilir.' : 'SMTP kapalı · Kopyalanabilir davet bağlantısı üretilir.'}</small>
                <button type="button" class="btn-orange" id="invSendBtn">${msIcon('send', 16)} Davet Oluştur</button>
              </div>
            </div>
          </div>

          <div style="font-size:12.5px;font-weight:600;color:var(--muted);margin-bottom:8px;">Gönderilen Davetler · ${invs.length}</div>
          <div style="max-height:280px;overflow-y:auto;">
            ${invs.length === 0 ? '<p style="color:var(--muted);text-align:center;padding:20px;margin:0;">Henüz yazar daveti oluşturulmadı.</p>' : invs.map((inv) => {
              const stLabel = inv.status === 'accepted' ? 'Kabul edildi' : (inv.is_expired ? 'Süresi doldu' : 'Bekliyor');
              const stStyle = inv.status === 'accepted'
                ? 'background:#e6f4ea;color:#137333'
                : (inv.is_expired ? 'background:#f1f3f4;color:#5f6368' : 'background:#fef7e0;color:#8a5300');
              return `
                <div class="gadget-box">
                  <div class="gadget-meta">
                    <strong>${esc(inv.email)} <span class="chip-label" style="margin-left:4px;${stStyle};">${stLabel}</span></strong>
                    <small>${inv.role === 'admin' ? 'Yönetici' : 'Yazar'} · ${esc(inv.created_formatted)}${inv.status === 'pending' && !inv.is_expired ? ' · Son geçerlilik: ' + esc(inv.expires_formatted) : ''}</small>
                  </div>
                  <div class="gadget-btns">
                    ${inv.invite_url ? `<button type="button" class="icon-btn sm" data-inv-copy="${esc(inv.invite_url)}" title="Davet bağlantısını kopyala">${msIcon('content_copy', 17)}</button>` : ''}
                    <button type="button" class="icon-btn sm danger" data-inv-del="${inv.id}" title="Daveti iptal et">${msIcon('delete', 17)}</button>
                  </div>
                </div>
              `;
            }).join('')}
          </div>
        `,
        footerHtml: `<button type="button" class="btn-outline" id="invClose">Kapat</button>`
      });
      document.getElementById('invClose').onclick = closeModal;
      const copyLast = document.getElementById('invCopyLastBtn');
      if (copyLast) {
        copyLast.onclick = async () => {
          const v = document.getElementById('invLastUrl').value;
          try { await navigator.clipboard.writeText(v); toast('Davet bağlantısı kopyalandı.'); }
          catch (_) { prompt('Davet bağlantısı:', v); }
        };
      }
      document.getElementById('invSendBtn').onclick = async () => {
        const btn = document.getElementById('invSendBtn');
        const email = document.getElementById('invEmail').value.trim();
        const role = document.getElementById('invRole').value;
        const message = document.getElementById('invMsg').value.trim();
        if (!email) { toast('Lütfen geçerli bir e-posta adresi girin.'); return; }
        btn.disabled = true;
        btn.textContent = 'Oluşturuluyor...';
        try {
          const res = await apiPost('send_invitation', { email, role, message });
          toast(res.mail_sent ? 'Davet e-postası gönderildi.' : 'Davet bağlantısı oluşturuldu.');
          openInviteAuthorModal(res);
        } catch (err) {
          toast(err.message);
          btn.disabled = false;
          btn.innerHTML = `${msIcon('send', 16)} Davet Oluştur`;
        }
      };
      modalBody.querySelectorAll('[data-inv-copy]').forEach((b) => {
        b.onclick = async () => {
          const u = b.dataset.invCopy;
          try { await navigator.clipboard.writeText(u); toast('Davet bağlantısı kopyalandı.'); }
          catch (_) { prompt('Davet bağlantısı:', u); }
        };
      });
      modalBody.querySelectorAll('[data-inv-del]').forEach((b) => {
        b.onclick = async () => {
          if (!confirm('Bu davet iptal edilsin mi?')) return;
          await apiPost('revoke_invitation', { id: parseInt(b.dataset.invDel, 10) });
          toast('Davet iptal edildi.');
          openInviteAuthorModal();
        };
      });
    } catch (err) { toast(err.message); }
  }

  function openEmailOptionsModal() {
    const s = state.blog.settings_arr || {};
    openModal({
      title: 'Abonelik ve Bildirim Seçenekleri',
      bodyHtml: `
        <div class="field">
          <label class="choice-row">
            <input type="checkbox" id="eoFollow" ${s.follow_by_email_enabled !== 0 ? 'checked' : ''}>
            <span><strong>E-posta ile takip et</strong><br><small style="color:var(--muted);">Ziyaretçilerin bloga e-posta ile abone olmasına izin ver.</small></span>
          </label>
          <label class="choice-row">
            <input type="checkbox" id="eoDouble" ${s.follow_double_optin ? 'checked' : ''}>
            <span><strong>Çift doğrulama · Onay bağlantısı</strong><br><small style="color:var(--muted);">Aboneliği etkinleştirmek için doğrulama e-postası gönderir.</small></span>
          </label>
          <label class="choice-row">
            <input type="checkbox" id="eoAutoNotify" ${s.auto_notify_subscribers !== 0 ? 'checked' : ''}>
            <span><strong>Yeni yayınları abonelere otomatik gönder</strong><br><small style="color:var(--muted);">Herkese açık yeni yayınlarda abonelere otomatik bildirim gönderilir.</small></span>
          </label>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="eoCancel">İptal</button><button class="btn-orange" id="eoSave">Kaydet</button>`
    });
    document.getElementById('eoCancel').onclick = closeModal;
    document.getElementById('eoSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            follow_by_email_enabled: document.getElementById('eoFollow').checked ? 1 : 0,
            follow_double_optin: document.getElementById('eoDouble').checked ? 1 : 0,
            auto_notify_subscribers: document.getElementById('eoAutoNotify').checked ? 1 : 0
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('Abonelik ve bildirim ayarları kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openSeoMetaModal() {
    const s = state.blog.settings_arr || {};
    openModal({
      title: 'Arama Motoru ve Meta Açıklama',
      bodyHtml: `
        <div class="field">
          <label class="choice-row">
            <input type="checkbox" id="smSearchVis" ${s.search_visible ? 'checked' : ''}>
            <span><strong>Arama motorlarına görünür</strong><br><small style="color:var(--muted);">Kapatıldığında blog sayfalarına noindex eklenir.</small></span>
          </label>
          <label class="choice-row">
            <input type="checkbox" id="smMetaOn" ${s.meta_description_enabled ? 'checked' : ''}>
            <span><strong>Arama açıklamasını etkinleştir</strong></span>
          </label>
        </div>
        <div class="field" style="margin-bottom:0;">
          <label>Arama Açıklaması</label>
          <textarea id="smMetaText" rows="3" placeholder="Arama sonuçlarında görünecek kısa blog açıklaması...">${esc(s.meta_description || '')}</textarea>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="smCancel">İptal</button><button class="btn-orange" id="smSave">Kaydet</button>`
    });
    document.getElementById('smCancel').onclick = closeModal;
    document.getElementById('smSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            search_visible: document.getElementById('smSearchVis').checked ? 1 : 0,
            meta_description_enabled: document.getElementById('smMetaOn').checked ? 1 : 0,
            meta_description: document.getElementById('smMetaText').value.trim()
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('SEO ve meta ayarları kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openAuthorPermissionsModal() {
    const perms = state.authorPermissions || {};
    const menuRows = [
      { key: 'section_posts', label: 'Yayınlar', desc: 'Blog yayınlarını görüntüleme, ekleme ve düzenleme' },
      { key: 'section_stats', label: 'İstatistikler', desc: 'Görüntüleme grafikleri ve trafik raporları' },
      { key: 'section_activity', label: 'Son Etkinlik', desc: 'Blog üzerindeki son etkinlik akışı' },
      { key: 'section_comments', label: 'Yorumlar', desc: 'Yorumları görüntüleme, yanıtlama ve onaylama' },
      { key: 'section_earnings', label: 'Kazançlar', desc: 'Ödeme yöntemleri, işlemler ve reklam kodları' },
      { key: 'section_pages', label: 'Sayfalar', desc: 'Statik sayfaları oluşturma ve yönetme' },
      { key: 'section_layout', label: 'Yerleşim', desc: 'Gadget ekleme, düzenleme ve silme' },
      { key: 'section_theme', label: 'Tema', desc: 'Tema değiştirme, XML düzenleyici ve renk paletleri' },
      { key: 'section_settings', label: 'Ayarlar', desc: 'Sol menüde Ayarlar sekmesini görüntüleme' },
      { key: 'section_reading', label: 'Okuma Listesi', desc: 'RSS/Atom blog takibi ve okuma listesi' },
      { key: 'section_trash', label: 'Çöp Kutusu', desc: 'Silinen öğeleri geri yükleme veya kalıcı silme' }
    ];
    const settingsRows = [
      { key: 'settings_basic', label: 'Ayarlar → Temel', desc: 'Blog bilgileri, site simgesi, Lightbox, arama motoru görünürlüğü, Yakında modu ve okuyucu erişimi' },
      { key: 'settings_comments', label: 'Ayarlar → Yorumlar', desc: 'Yorum izinleri, denetim ve yorumcu engelleme' },
      { key: 'settings_security', label: 'Ayarlar → Gizlilik ve Güvenlik', desc: 'Yakında modu, korunan sistem dosyaları ve okuyucu erişimi' },
      { key: 'settings_urls', label: 'Ayarlar → Yayınlama, URL ve RSS', desc: 'Kalıcı bağlantılar, URL köprüleri ve RSS beslemesi' },
      { key: 'settings_mail', label: 'Ayarlar → E-posta ve Abonelik', desc: 'SMTP bilgileri, aboneler, iletişim gelen kutusu ve mail kayıtları' },
      { key: 'settings_seo', label: 'Ayarlar → SEO ve Bot Koruması', desc: 'Meta açıklama, 404, yönlendirmeler, robots.txt, llms.txt ve AI koruma' },
      { key: 'settings_manage', label: 'Ayarlar → Blogu Yönet', desc: 'İçerik içe aktarma ve yedek indirme' }
    ];
    const renderPermGroup = (title, icoName, list) => `
      <div style="margin-bottom:14px;">
        <div style="display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--orange-text);margin-bottom:8px;">
          ${msIcon(icoName, 16)}<span>${esc(title)}</span>
        </div>
        <div class="field" style="display:flex;flex-direction:column;gap:7px;margin-bottom:0;">
          ${list.map((r) => `
            <label class="choice-row">
              <input type="checkbox" class="ap-chk" value="${r.key}" ${parseInt(perms[r.key] || 0, 10) ? 'checked' : ''}>
              <span><strong>${esc(r.label)}</strong><br><small style="color:var(--muted);">${esc(r.desc)}</small></span>
            </label>
          `).join('')}
        </div>
      </div>
    `;
    openModal({
      title: 'Yazar İzinleri · Menü ve Ayarlar',
      wide: true,
      bodyHtml: `
        <p style="margin-top:0;color:var(--muted);font-size:13px;">Yazar rolündeki kullanıcıların yönetim panelinde görebileceği ve düzenleyebileceği sol menü elemanlarını ve ayar alt gruplarını seçin. <strong>Kullanıcı yönetimi</strong>, <strong>yazar davet etme</strong>, <strong>yeni blog oluşturma</strong>, <strong>yayınlara widget ekleme</strong> ve <strong>blog silme</strong> her zaman yalnızca Yöneticilere açıktır.</p>
        ${renderPermGroup('Sol Menü Elemanları', 'widgets', menuRows)}
        ${renderPermGroup('Ayarlar Alt Bölümleri', 'settings', settingsRows)}
      `,
      footerHtml: `<button class="btn-outline" id="apCancel">İptal</button><button class="btn-orange" id="apSave">İzinleri Kaydet</button>`
    });
    document.getElementById('apCancel').onclick = closeModal;
    document.getElementById('apSave').onclick = async () => {
      const next = {};
      modalBody.querySelectorAll('.ap-chk').forEach((c) => { next[c.value] = c.checked ? 1 : 0; });
      next.settings_posts = next.settings_basic || 0;
      try {
        const res = await apiPost('save_settings', { settings: { author_permissions: next } });
        state.blog = res.blog;
        state.authorPermissions = res.author_permissions || next;
        closeModal();
        toast('Yazar izinleri kaydedildi!');
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  async function openMailHubModal(initialTab = 'inbox') {
    try {
      const [msgData, logData] = await Promise.all([
        apiGet('list_contact_messages'),
        apiGet('list_mail_logs')
      ]);
      const msgs = msgData.messages || [];
      const logs = logData.logs || [];
      const isLogs = initialTab === 'logs';
      openModal({
        title: 'İletişim Kutusu ve E-posta Kayıtları',
        wide: true,
        bodyHtml: `
          <div class="tab-bar">
            <button type="button" class="tab-btn ${!isLogs ? 'active' : ''}" id="mhTabInbox">${msIcon('inbox', 15)} Gelen Kutusu · ${msgs.length}</button>
            <button type="button" class="tab-btn ${isLogs ? 'active' : ''}" id="mhTabLogs">${msIcon('history', 15)} E-posta Kayıtları · ${logs.length}</button>
          </div>
          <div id="mhPaneInbox" style="display:${!isLogs ? 'block' : 'none'};">
            ${msgs.length === 0
              ? '<p style="color:var(--muted);text-align:center;padding:28px;">Henüz iletişim formu mesajı yok. Yerleşim sayfasından <strong>ContactForm</strong> widget\'ını ekleyebilirsiniz.</p>'
              : `<div style="max-height:380px;overflow-y:auto;">${msgs.map((m) => `
                  <div class="gadget-box" style="align-items:flex-start;flex-direction:column;gap:6px;padding:12px;">
                    <div style="display:flex;justify-content:space-between;width:100%;align-items:center;gap:8px;flex-wrap:wrap;">
                      <div>
                        <strong>${esc(m.name)}</strong>
                        <span style="color:var(--muted);font-size:12px;"> &lt;${esc(m.email)}&gt; · ${esc(m.created_at)}</span>
                      </div>
                      <div style="display:flex;gap:6px;align-items:center;">
                        <span style="font-size:11px;padding:2px 7px;border-radius:10px;background:${parseInt(m.is_read, 10) ? '#e6f4ea;color:#137333' : (parseInt(m.mail_sent, 10) ? '#e8f0fe;color:#1967d2' : '#f1f3f4;color:#5f6368')};">${parseInt(m.is_read, 10) ? 'Yanıtlandı' : (parseInt(m.mail_sent, 10) ? 'E-posta gitti' : 'Yeni')}</span>
                        <button type="button" class="icon-btn sm" data-cm-reply="${m.id}" title="Mesajı yanıtla">${msIcon('reply', 18)}</button>
                        <button type="button" class="icon-btn sm danger" data-cm-del="${m.id}" title="Sil">${msIcon('delete', 18)}</button>
                      </div>
                    </div>
                    <div style="font-size:13px;white-space:pre-wrap;color:var(--text);width:100%;">${esc(m.message)}</div>
                  </div>
                `).join('')}</div>`}
          </div>
          <div id="mhPaneLogs" style="display:${isLogs ? 'block' : 'none'};">
            <p style="margin:0 0 10px;font-size:12.5px;color:var(--muted);">SMTP Durumu: <strong style="color:${logData.smtp_configured ? '#137333' : '#d93025'};">${logData.smtp_configured ? 'Yapılandırıldı ✓' : 'Yapılandırılmadı — Ayarlar → E-posta ve Abonelik → SMTP'}</strong></p>
            <div style="max-height:360px;overflow-y:auto;">
              ${logs.length === 0 ? '<p style="color:var(--muted);text-align:center;padding:24px;">Henüz e-posta gönderim kaydı yok.</p>' : logs.map((l) => `
                <div class="gadget-box" style="align-items:flex-start;">
                  <div class="gadget-meta">
                    <strong>${esc(l.to)} — ${esc(l.subject)}</strong>
                    <small>${esc(l.time)} · ${esc(l.detail)}</small>
                  </div>
                  <span style="font-size:11.5px;font-weight:600;color:${l.ok ? '#137333' : '#c5221f'};white-space:nowrap;">${l.ok ? '✓ Başarılı' : '✗ Hata'}</span>
                </div>
              `).join('')}
            </div>
          </div>
        `,
        footerHtml: `<button class="btn-outline" id="mhClose">Kapat</button>`
      });
      const tIn = document.getElementById('mhTabInbox');
      const tLg = document.getElementById('mhTabLogs');
      const pIn = document.getElementById('mhPaneInbox');
      const pLg = document.getElementById('mhPaneLogs');
      tIn.onclick = () => { tIn.classList.add('active'); tLg.classList.remove('active'); pIn.style.display = 'block'; pLg.style.display = 'none'; };
      tLg.onclick = () => { tLg.classList.add('active'); tIn.classList.remove('active'); pLg.style.display = 'block'; pIn.style.display = 'none'; };
      document.getElementById('mhClose').onclick = closeModal;
      modalBody.querySelectorAll('[data-cm-reply]').forEach((b) => {
        b.onclick = () => {
          const msg = msgs.find((x) => parseInt(x.id, 10) === parseInt(b.dataset.cmReply, 10));
          if (msg) openReplyContactModal(msg);
        };
      });
      modalBody.querySelectorAll('[data-cm-del]').forEach((b) => {
        b.onclick = async () => {
          if (!confirm('Bu iletişim mesajı silinsin mi?')) return;
          await apiPost('delete_contact_message', { id: parseInt(b.dataset.cmDel, 10) });
          toast('Mesaj silindi.');
          openMailHubModal('inbox');
        };
      });
    } catch (err) { toast(err.message); }
  }

  function openReplyContactModal(m) {
    openModal({
      title: `Mesajı Yanıtla — ${m.name}`,
      wide: true,
      bodyHtml: `
        <div style="background:#f8f9fa;border:1px solid var(--border-light);border-left:3px solid var(--orange);border-radius:6px;padding:10px 12px;margin-bottom:14px;font-size:12.5px;">
          <div style="color:var(--muted);margin-bottom:4px;"><strong>${esc(m.name)}</strong> &lt;${esc(m.email)}&gt; · ${esc(m.created_at)}</div>
          <div style="white-space:pre-wrap;color:var(--text);">${esc(m.message)}</div>
        </div>
        <div class="field">
          <label>Alıcı</label>
          <input type="text" value="${esc(m.email)}" disabled style="background:#f1f3f4;">
        </div>
        <div class="field">
          <label>Konu</label>
          <input type="text" id="cmReplySubj" value="${esc('Re: ' + state.blog.title + ' - İletişim')}">
        </div>
        <div class="field">
          <label>Yanıtınız</label>
          <textarea id="cmReplyBody" rows="5" placeholder="Ziyaretçiye yanıtınızı yazın..."></textarea>
        </div>
      `,
      footerHtml: `<button type="button" class="btn-outline" id="cmReplyBack">← Gelen Kutusu</button><button type="button" class="btn-orange" id="cmReplySend">${msIcon('send', 16)} Yanıtı Gönder</button>`
    });
    document.getElementById('cmReplyBack').onclick = () => openMailHubModal('inbox');
    document.getElementById('cmReplySend').onclick = async () => {
      const btn = document.getElementById('cmReplySend');
      const subject = document.getElementById('cmReplySubj').value.trim();
      const message = document.getElementById('cmReplyBody').value.trim();
      if (!message) { toast('Lütfen yanıt mesajınızı yazın.'); return; }
      btn.disabled = true;
      btn.textContent = 'Gönderiliyor...';
      try {
        const res = await apiPost('reply_contact_message', { id: m.id, subject, message });
        toast(res.message || 'Yanıt gönderildi!');
        openMailHubModal('inbox');
      } catch (err) {
        toast('Gönderme hatası: ' + err.message);
        btn.disabled = false;
        btn.innerHTML = `${msIcon('send', 16)} Yanıtı Gönder`;
      }
    };
  }

  function openComingSoonModal() {
    const s = state.blog.settings_arr || {};
    const pvUrl = (state.blogUrl || '/').replace(/\/$/, '') + '/?coming_soon_preview=1';
    openModal({
      title: 'Yakında Sayfası',
      wide: true,
      bodyHtml: `
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
          <label class="choice-row" style="margin:0 !important;flex:1;">
            <input type="checkbox" id="csEnabled" ${s.coming_soon_enabled ? 'checked' : ''}>
            <span><strong>Yakında modunu etkinleştir</strong></span>
          </label>
          <a class="btn-outline" href="${esc(pvUrl)}" target="_blank">${msIcon('visibility', 16)} Önizle</a>
        </div>
        <div class="color-grid">
          <div class="field">
            <label>Animasyonlu Renk Teması</label>
            <select id="csTheme">
              <option value="blogger_cycle" ${(s.coming_soon_theme || 'blogger_cycle') === 'blogger_cycle' ? 'selected' : ''}>Blogger.com Renk Geçişli</option>
              <option value="terracotta" ${s.coming_soon_theme === 'terracotta' ? 'selected' : ''}>Blogger Turuncu / Terracotta</option>
              <option value="teal" ${s.coming_soon_theme === 'teal' ? 'selected' : ''}>Okyanus Teal</option>
              <option value="indigo" ${s.coming_soon_theme === 'indigo' ? 'selected' : ''}>Lacivert / İndigo</option>
              <option value="dark" ${s.coming_soon_theme === 'dark' ? 'selected' : ''}>Koyu Gece</option>
            </select>
          </div>
          <div class="field">
            <label>Üst Rozet Metni — İsteğe bağlı</label>
            <input type="text" id="csBadge" value="${esc(s.coming_soon_badge || '')}" placeholder="Örn: YAKINDA">
          </div>
        </div>
        <div class="field">
          <label>Ana Başlık</label>
          <input type="text" id="csTitle" value="${esc(s.coming_soon_title || '')}" placeholder="${esc(state.blog.title)}">
        </div>
        <div class="field">
          <label>Alt Açıklama</label>
          <textarea id="csSubtitle" rows="2" placeholder="Kısa bilgilendirme metni...">${esc(s.coming_soon_subtitle || '')}</textarea>
        </div>
        <div class="color-grid">
          <div class="field"><label>Ana Buton Metni — İsteğe bağlı</label><input type="text" id="csBtnText" value="${esc(s.coming_soon_btn_text || '')}" placeholder="Örn: İletişim"></div>
          <div class="field"><label>Ana Buton URL</label><input type="text" id="csBtnUrl" value="${esc(s.coming_soon_btn_url || '')}" placeholder="https://..."></div>
          <div class="field"><label>İkincil Buton Metni — İsteğe bağlı</label><input type="text" id="csBtn2Text" value="${esc(s.coming_soon_btn2_text || '')}" placeholder="Örn: Instagram"></div>
          <div class="field"><label>İkincil Buton URL</label><input type="text" id="csBtn2Url" value="${esc(s.coming_soon_btn2_url || '')}" placeholder="https://..."></div>
          <div class="field"><label>Üst Menü Butonu Metni — İsteğe bağlı</label><input type="text" id="csNavText" value="${esc(s.coming_soon_nav_btn_text || '')}" placeholder="Boş bırakılabilir"></div>
          <div class="field"><label>Üst Menü Butonu URL</label><input type="text" id="csNavUrl" value="${esc(s.coming_soon_nav_btn_url || '')}" placeholder="/admin"></div>
        </div>
        <div class="color-grid">
          <div class="field"><label>Geri Sayım Tarihi — İsteğe bağlı</label><input type="datetime-local" id="csCountdown" value="${esc((s.coming_soon_countdown || '').replace(' ', 'T').slice(0, 16))}"></div>
          <div class="field"><label>Altbilgi Metni</label><input type="text" id="csFooter" value="${esc(s.coming_soon_footer || '')}" placeholder="© ${new Date().getFullYear()} ${esc(state.blog.title)}"></div>
        </div>
        <div class="field">
          <label class="choice-row">
            <input type="checkbox" id="csShowSub" ${s.coming_soon_show_subscribe !== 0 ? 'checked' : ''}>
            <span>E-posta ile haber ver formunu göster</span>
          </label>
        </div>
        <div class="color-grid">
          <div class="field"><label>E-posta Alanı Yer Tutucusu</label><input type="text" id="csSubPh" value="${esc(s.coming_soon_subscribe_placeholder || '')}" placeholder="E-posta adresiniz..."></div>
          <div class="field"><label>Abone Butonu Metni</label><input type="text" id="csSubBtn" value="${esc(s.coming_soon_subscribe_btn || '')}" placeholder="Beni Bilgilendir"></div>
        </div>
      `,
      footerHtml: `<button type="button" class="btn-outline" id="csCancel">İptal</button><button type="button" class="btn-orange" id="csSave">${msIcon('check', 16)} Kaydet</button>`
    });
    document.getElementById('csCancel').onclick = closeModal;
    document.getElementById('csSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            coming_soon_enabled: document.getElementById('csEnabled').checked ? 1 : 0,
            coming_soon_theme: document.getElementById('csTheme').value,
            coming_soon_badge: document.getElementById('csBadge').value.trim(),
            coming_soon_title: document.getElementById('csTitle').value.trim(),
            coming_soon_subtitle: document.getElementById('csSubtitle').value.trim(),
            coming_soon_btn_text: document.getElementById('csBtnText').value.trim(),
            coming_soon_btn_url: document.getElementById('csBtnUrl').value.trim(),
            coming_soon_btn2_text: document.getElementById('csBtn2Text').value.trim(),
            coming_soon_btn2_url: document.getElementById('csBtn2Url').value.trim(),
            coming_soon_nav_btn_text: document.getElementById('csNavText').value.trim(),
            coming_soon_nav_btn_url: document.getElementById('csNavUrl').value.trim(),
            coming_soon_countdown: (document.getElementById('csCountdown').value || '').replace('T', ' '),
            coming_soon_footer: document.getElementById('csFooter').value.trim(),
            coming_soon_show_subscribe: document.getElementById('csShowSub').checked ? 1 : 0,
            coming_soon_subscribe_placeholder: document.getElementById('csSubPh').value.trim() || 'E-posta adresiniz...',
            coming_soon_subscribe_btn: document.getElementById('csSubBtn').value.trim() || 'Beni Bilgilendir'
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('Yakında sayfası ayarları kaydedildi!');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openReaderAccessModal() {
    const s = state.blog.settings_arr || {};
    const cur = s.reader_access || 'public';
    openModal({
      title: 'Okuyucu Erişimi',
      bodyHtml: `
        <div class="field">
          <label class="choice-row">
            <input type="radio" name="raMode" value="public" ${cur !== 'private' ? 'checked' : ''}>
            <span><strong>Herkese açık</strong><br><small style="color:var(--muted)">Tüm ziyaretçiler okuyabilir.</small></span>
          </label>
          <label class="choice-row">
            <input type="radio" name="raMode" value="private" ${cur === 'private' ? 'checked' : ''}>
            <span><strong>Özel okuyucular</strong><br><small style="color:var(--muted)">Yalnızca kayıtlı aboneler ve yöneticiler.</small></span>
          </label>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="raCancel">İptal</button><button class="btn-orange" id="raSave">Kaydet</button>`
    });
    document.getElementById('raCancel').onclick = closeModal;
    document.getElementById('raSave').onclick = async () => {
      try {
        const sel = modalBody.querySelector('input[name="raMode"]:checked');
        const val = sel ? sel.value : 'public';
        const res = await apiPost('save_settings', { settings: { reader_access: val } });
        state.blog = res.blog;
        closeModal();
        toast(val === 'private' ? 'Özel okuyucu modu etkinleştirildi.' : 'Blog herkese açık yapıldı.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function getCommentWhoLabel(val) {
    const map = {
      anyone: 'Herkes — İsimsiz dahil',
      name_contact: 'Ad Soyad ve E-posta / Web Sitesi ile',
      name_email: 'Ad Soyad ve E-posta / Web Sitesi ile',
      name_url: 'Ad Soyad ve E-posta / Web Sitesi ile',
      registered: 'Yalnızca kayıtlı kullanıcılar'
    };
    return map[val] || map.name_contact;
  }

  function openCommentRulesModal() {
    const s = state.blog.settings_arr || {};
    const rawCur = s.comment_who || 'name_contact';
    const cur = (rawCur === 'name_email' || rawCur === 'name_url') ? 'name_contact' : rawCur;
    const modAlways = s.comment_moderation === 'always';
    const notifyOn = parseInt(s.comment_notify_email === undefined ? 1 : s.comment_notify_email, 10) !== 0;
    openModal({
      title: 'Yorum İzinleri ve Denetim',
      bodyHtml: `
        <div class="field">
          <label>Kimler yorum yapabilir?</label>
          <label class="choice-row"><input type="radio" name="cwMode" value="name_contact" ${cur === 'name_contact' ? 'checked' : ''}><span><strong>Ad Soyad ve E-posta / Web Sitesi ile</strong><br><small style="color:var(--muted)">Ziyaretçiler Ad Soyad alanını zorunlu, E-posta ve Web sitesi alanlarını isteğe bağlı olarak doldurup yorum yapar.</small></span></label>
          <label class="choice-row"><input type="radio" name="cwMode" value="anyone" ${cur === 'anyone' ? 'checked' : ''}><span><strong>Herkes — İsimsiz dahil</strong><br><small style="color:var(--muted)">İsim veya iletişim bilgisi girmeden de yorum yapılabilir.</small></span></label>
          <label class="choice-row"><input type="radio" name="cwMode" value="registered" ${cur === 'registered' ? 'checked' : ''}><span><strong>Yalnızca kayıtlı kullanıcılar</strong><br><small style="color:var(--muted)">Sadece oturum açmış yöneticiler ve özel okuyucular yorum yapabilir.</small></span></label>
        </div>
        <div class="field" style="margin-bottom:0;padding-top:10px;border-top:1px solid var(--border-light);">
          <label class="choice-row">
            <input type="checkbox" id="cwModAlways" ${modAlways ? 'checked' : ''}>
            <span><strong>Yorumları yayınlanmadan önce denetle</strong><br><small style="color:var(--muted)">Yeni yorumlar onaylanana kadar beklemeye alınır.</small></span>
          </label>
          <label class="choice-row" style="margin-bottom:0!important;">
            <input type="checkbox" id="cwNotifyEmail" ${notifyOn ? 'checked' : ''}>
            <span><strong>Yeni yorumlarda yönetici ve yazara e-posta bildirimi gönder</strong><br><small style="color:var(--muted)">E-posta ayarları yapılandırılmışsa yeni yorum geldiğinde ilgili yazar ve yöneticilere bildirim gönderilir.</small></span>
          </label>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="cwCancel">İptal</button><button class="btn-orange" id="cwSave">Kaydet</button>`
    });
    document.getElementById('cwCancel').onclick = closeModal;
    document.getElementById('cwSave').onclick = async () => {
      try {
        const sel = modalBody.querySelector('input[name="cwMode"]:checked');
        const res = await apiPost('save_settings', {
          settings: {
            comment_who: sel ? sel.value : 'name_contact',
            comment_moderation: document.getElementById('cwModAlways').checked ? 'always' : 'never',
            comment_notify_email: document.getElementById('cwNotifyEmail').checked ? 1 : 0
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('Yorum ayarları güncellendi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openFaviconModal() {
    const s = state.blog.settings_arr || {};
    const cur = s.favicon || '';
    openModal({
      title: 'Site Simgesi',
      bodyHtml: `
        ${cur ? `<div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;padding:10px;background:#fafafa;border-radius:6px;border:1px solid var(--border-light);"><img src="${esc(cur)}" alt="" style="width:32px;height:32px;object-fit:contain;"><div><strong style="font-size:13px;">Mevcut Simge</strong><div style="font-size:11.5px;color:var(--muted);word-break:break-all;">${esc(cur)}</div></div></div>` : ''}
        <div class="field">
          <label>Cihazdan Favicon Dosyası Yükle</label>
          <input type="file" id="favFileInput" accept=".ico,.png,.svg,.webp,.jpg,.jpeg,image/*">
          <small style="color:var(--muted);display:block;margin-top:4px;">ICO, PNG, SVG veya WEBP formatında kare bir görsel seçin.</small>
          <div class="file-rename-box" id="favRenameBox" style="display:none;">
            <img id="favFilePrev" class="file-preview-thumb" src="" alt="" style="object-fit:contain;background:#fff;">
            <div class="file-rename-col">
              <label for="favCustomName">${msIcon('edit', 14)} <span>Kaydedilecek Dosya Adı</span></label>
              <div class="file-rename-input-row">
                <input type="text" id="favCustomName" placeholder="favicon">
                <span class="file-ext-pill" id="favExtPill">.png</span>
              </div>
            </div>
          </div>
        </div>
        <div class="field">
          <label>veya Simge URL Adresi</label>
          <input type="text" id="favUrlInput" value="${esc(cur)}" placeholder="https://...">
        </div>
      `,
      footerHtml: `${cur ? '<button class="btn-outline" id="favReset">Varsayılana Dön</button>' : ''}<button class="btn-outline" id="favCancel">İptal</button><button class="btn-orange" id="favSave">Kaydet</button>`
    });
    const favFileEl = document.getElementById('favFileInput');
    if (favFileEl) {
      favFileEl.onchange = () => {
        const f = favFileEl.files && favFileEl.files[0];
        const box = document.getElementById('favRenameBox');
        if (!f || !box) { if (box) box.style.display = 'none'; return; }
        const parts = splitFileName(f.name);
        const nameIn = document.getElementById('favCustomName');
        const extEl = document.getElementById('favExtPill');
        const prevEl = document.getElementById('favFilePrev');
        if (nameIn) nameIn.value = parts.base;
        if (extEl) extEl.textContent = parts.ext || '';
        if (prevEl) prevEl.src = URL.createObjectURL(f);
        box.style.display = 'flex';
        if (nameIn) { nameIn.focus(); nameIn.select(); }
      };
    }
    document.getElementById('favCancel').onclick = closeModal;
    const resetBtn = document.getElementById('favReset');
    if (resetBtn) resetBtn.onclick = async () => {
      try {
        const res = await apiPost('save_settings', { settings: { favicon: '' } });
        state.blog = res.blog;
        closeModal();
        toast('Varsayılan simgeye dönüldü.');
        renderSettingsSection();
      } catch (err) { toast(err.message); }
    };
    document.getElementById('favSave').onclick = async () => {
      try {
        let finalUrl = document.getElementById('favUrlInput').value.trim();
        const fileEl = document.getElementById('favFileInput');
        if (fileEl.files && fileEl.files[0]) {
          toast('Favicon yükleniyor...');
          const customName = (document.getElementById('favCustomName') || {}).value || '';
          const up = await uploadMediaWithName(fileEl.files[0], customName);
          finalUrl = up.url;
        }
        const res = await apiPost('save_settings', { settings: { favicon: finalUrl } });
        state.blog = res.blog;
        closeModal();
        toast('Site simgesi kaydedildi!');
        renderSettingsSection();
      } catch (err) { toast('Hata: ' + err.message); }
    };
  }

  function openProtectedFilesModal() {
    const s = state.blog.settings_arr || {};
    const list = Array.isArray(s.protected_files_list) ? s.protected_files_list : ['install', 'llms', 'robots', 'ads', 'sitemap', 'feeds'];
    const customUrls = s.protected_custom_urls || '';
    const items = [
      { key: 'install', label: 'Kurulum ve sistem kontrol sayfası — /install' },
      { key: 'llms', label: 'Yapay zeka özet dosyası — /llms.txt ve /lllm.txt' },
      { key: 'sitemap', label: 'Site haritası — /sitemap.xml' },
      { key: 'robots', label: 'Tarayıcı kuralları — /robots.txt' },
      { key: 'ads', label: 'Reklam yetkilendirme — /ads.txt' },
      { key: 'feeds', label: 'RSS ve Atom akışları' },
      { key: 'documentation', label: 'CSS Dokümantasyon sayfası — /documentation' }
    ];
    openModal({
      title: 'Korunan Sistem Dosyaları ve Özel URL Yolları',
      wide: true,
      bodyHtml: `
        <div class="field">
          ${items.map((it) => `
            <label class="choice-row">
              <input type="checkbox" class="pf-chk" value="${it.key}" ${list.includes(it.key) ? 'checked' : ''}>
              <span>${esc(it.label)}</span>
            </label>
          `).join('')}
        </div>
        <div class="field">
          <label>Özel Korunan URL'ler</label>
          <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px;">
            <button type="button" class="btn-outline btn-sm" data-add-pf="/p/gizli">+ /p/gizli</button>
            <button type="button" class="btn-outline btn-sm" data-add-pf="/ozel/*">+ /ozel/*</button>
            <button type="button" class="btn-outline btn-sm" data-add-pf="/yedek/*">+ /yedek/*</button>
            <button type="button" class="btn-outline btn-sm" data-add-pf="/api/*">+ /api/*</button>
          </div>
          <textarea id="pfCustomUrls" rows="4" placeholder="/p/gizli-sayfa&#10;/ozel-notlar/*&#10;/rapor.json">${esc(customUrls)}</textarea>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="pfCancel">İptal</button><button class="btn-orange" id="pfSave">Kaydet</button>`
    });
    modalBody.querySelectorAll('[data-add-pf]').forEach((b) => {
      b.onclick = () => {
        const ta = document.getElementById('pfCustomUrls');
        const lines = ta.value.split('\n').map((x) => x.trim()).filter(Boolean);
        if (!lines.includes(b.dataset.addPf)) lines.push(b.dataset.addPf);
        ta.value = lines.join('\n');
      };
    });
    document.getElementById('pfCancel').onclick = closeModal;
    document.getElementById('pfSave').onclick = async () => {
      try {
        const selected = Array.from(modalBody.querySelectorAll('.pf-chk:checked')).map((el) => el.value);
        const customText = document.getElementById('pfCustomUrls').value.trim();
        const res = await apiPost('save_settings', {
          settings: {
            protected_files_list: selected,
            protected_custom_urls: customText,
            protect_sensitive_files: 1
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('Dosya ve URL koruma ayarları kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function getPagePermalinkPreviewLabel(s) {
    const mode = s.page_permalink_structure || 'p_clean';
    const customPat = (s.page_permalink_custom_pattern || '/p/{slug}').replace(/^\/+/, '');
    const map = {
      blogger: 'Blogger Klasik — /p/hakkinda.html',
      p_clean: 'Kısa /p/ — /p/hakkinda',
      sayfa_clean: 'Türkçe /sayfa/ — /sayfa/hakkinda',
      root_html: 'Kısa HTML — /hakkinda.html',
      root_clean: 'Sade — /hakkinda',
      custom: 'Özel Şablon — /' + customPat
    };
    return map[mode] || map.p_clean;
  }

  function openBlogDomainModal() {
    const s = state.blog.settings_arr || {};
    const curDom = s.canonical_domain || '';

    openModal({
      title: 'Alan Adı Ayarı',
      bodyHtml: `
        <div class="field" style="margin-bottom:0;">
          <label for="blogDomainInput">Ana domain veya subdomain</label>
          <input type="text" id="blogDomainInput" value="${esc(curDom)}" placeholder="ornek.com veya blog.ornek.com">
          <small style="color:var(--muted);display:block;margin-top:6px;">Bu blogun barındırılacağı ana domaini (ör. <code>ismailsevik.com</code>) veya subdomaini (ör. <code>blog.ismailsevik.com</code>) girin. Varsayılan alan adını kullanmak için boş bırakın.</small>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="domCancel">İptal</button><button class="btn-orange" id="domSave">${msIcon('check', 16)} Kaydet</button>`
    });

    const domIn = document.getElementById('blogDomainInput');
    const cleanHostJs = (v) => String(v || '').trim()
      .replace(/^https?:\/\//i, '')
      .replace(/[/?#].*$/, '')
      .replace(/\.+$/, '')
      .toLowerCase();

    document.getElementById('domCancel').onclick = closeModal;
    document.getElementById('domSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            canonical_domain: cleanHostJs(domIn.value)
          }
        });
        state.blog = res.blog;
        if (res.base_url) state.baseUrl = res.base_url;
        if (res.blog_url) state.blogUrl = res.blog_url;
        closeModal();
        toast('Alan adı ayarı kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openPermalinksModal(initialTab = 'post') {
    const s = state.blog.settings_arr || {};
    const curPost = s.permalink_structure || 'blogger_clean';
    const patPost = s.permalink_custom_pattern || '/{year}/{month}/{slug}';
    const curPage = s.page_permalink_structure || 'p_clean';
    const patPage = s.page_permalink_custom_pattern || '/p/{slug}';
    const isPageTab = initialTab === 'page';
    const b = state.blog || {};

    openModal({
      title: 'Kalıcı Bağlantılar',
      wide: true,
      bodyHtml: `
        <div class="tab-bar">
          <button type="button" class="tab-btn ${!isPageTab ? 'active' : ''}" id="pmTabPost">Yayın URL Yapısı</button>
          <button type="button" class="tab-btn ${isPageTab ? 'active' : ''}" id="pmTabPage">Sayfa URL Yapısı</button>
        </div>
        <div id="pmPanePost" style="display:${!isPageTab ? 'block' : 'none'};">
          <div style="background:#f8f9fa;border:1px solid var(--border-light);border-radius:8px;padding:9px 12px;margin-bottom:12px;font-size:12.5px;">
            <span style="color:var(--muted);">Önizleme:</span> <code id="pmLivePreview" style="color:#d84315;font-weight:600;word-break:break-all;"></code>
          </div>
          <div class="field">
            <label class="choice-row"><input type="radio" name="pmStruct" value="blogger_clean" ${curPost === 'blogger_clean' ? 'checked' : ''}><span><strong>Blogger Uzantısız</strong> <code>/2026/12/yayin-basligi</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="blogger" ${curPost === 'blogger' ? 'checked' : ''}><span><strong>Blogger Klasik HTML</strong> <code>/2026/12/yayin-basligi.html</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="ymd_clean" ${curPost === 'ymd_clean' ? 'checked' : ''}><span><strong>Yıl / Ay / Gün Uzantısız</strong> <code>/2026/12/01/yayin-basligi</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="ymd" ${curPost === 'ymd' ? 'checked' : ''}><span><strong>Yıl / Ay / Gün HTML</strong> <code>/2026/12/01/yayin-basligi.html</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="slug" ${curPost === 'slug' ? 'checked' : ''}><span><strong>Sade Yazı Adı</strong> <code>/yayin-basligi</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="slug_html" ${curPost === 'slug_html' ? 'checked' : ''}><span><strong>Kısa HTML</strong> <code>/yayin-basligi.html</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="post_id" ${curPost === 'post_id' ? 'checked' : ''}><span><strong>Sayısal Kimlik</strong> <code>/post/123</code></span></label>
            <label class="choice-row"><input type="radio" name="pmStruct" value="custom" ${curPost === 'custom' ? 'checked' : ''}><span><strong>Özel Şablon</strong></span></label>
          </div>
          <div class="field" style="margin-bottom:8px;">
            <label>Özel Yayın Şablonu</label>
            <div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:6px;">
              ${['{year}', '{month}', '{day}', '{category}', '{slug}', '{id}'].map((t) => `<button type="button" class="btn-outline btn-sm" data-pm-tag="${t}" style="padding:2px 8px;font-size:11.5px;font-family:'Roboto Mono',Consolas,monospace;">+${t}</button>`).join('')}
            </div>
            <input type="text" id="pmCustomInput" value="${esc(patPost)}" placeholder="/blog/{year}/{slug}">
          </div>
        </div>
        <div id="pmPanePage" style="display:${isPageTab ? 'block' : 'none'};">
          <div style="background:#f8f9fa;border:1px solid var(--border-light);border-radius:8px;padding:9px 12px;margin-bottom:12px;font-size:12.5px;">
            <span style="color:var(--muted);">Önizleme:</span> <code id="pgPmLivePreview" style="color:#d84315;font-weight:600;word-break:break-all;"></code>
          </div>
          <div class="field">
            <label class="choice-row"><input type="radio" name="pgPmStruct" value="blogger" ${curPage === 'blogger' ? 'checked' : ''}><span><strong>Blogger Klasik</strong> <code>/p/hakkinda.html</code></span></label>
            <label class="choice-row"><input type="radio" name="pgPmStruct" value="p_clean" ${curPage === 'p_clean' ? 'checked' : ''}><span><strong>Uzantısız /p/</strong> <code>/p/hakkinda</code></span></label>
            <label class="choice-row"><input type="radio" name="pgPmStruct" value="sayfa_clean" ${curPage === 'sayfa_clean' ? 'checked' : ''}><span><strong>Türkçe /sayfa/</strong> <code>/sayfa/hakkinda</code></span></label>
            <label class="choice-row"><input type="radio" name="pgPmStruct" value="root_html" ${curPage === 'root_html' ? 'checked' : ''}><span><strong>Kısa HTML</strong> <code>/hakkinda.html</code></span></label>
            <label class="choice-row"><input type="radio" name="pgPmStruct" value="root_clean" ${curPage === 'root_clean' ? 'checked' : ''}><span><strong>Sade</strong> <code>/hakkinda</code></span></label>
            <label class="choice-row"><input type="radio" name="pgPmStruct" value="custom" ${curPage === 'custom' ? 'checked' : ''}><span><strong>Özel Şablon</strong></span></label>
          </div>
          <div class="field" style="margin-bottom:8px;">
            <label>Özel Sayfa Şablonu</label>
            <div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:6px;">
              ${['{slug}', '{id}'].map((t) => `<button type="button" class="btn-outline btn-sm" data-pg-tag="${t}" style="padding:2px 8px;font-size:11.5px;font-family:'Roboto Mono',Consolas,monospace;">+${t}</button>`).join('')}
            </div>
            <input type="text" id="pgPmCustomInput" value="${esc(patPage)}" placeholder="/page/{slug}">
          </div>
        </div>
        <p style="margin:6px 0 0;font-size:12px;color:var(--muted);">Tüm yayın ve sayfa bağlantıları doğrudan alan adınızın altında seçtiğiniz kalıcı bağlantı yapısına göre oluşturulur.</p>
      `,
      footerHtml: `<button class="btn-outline" id="pmCancel">İptal</button><button class="btn-orange" id="pmSave">Kaydet</button>`
    });

    const tPost = document.getElementById('pmTabPost');
    const tPage = document.getElementById('pmTabPage');
    const pPost = document.getElementById('pmPanePost');
    const pPage = document.getElementById('pmPanePage');
    const pmCustomIn = document.getElementById('pmCustomInput');
    const pgCustomIn = document.getElementById('pgPmCustomInput');
    const pmPrevEl = document.getElementById('pmLivePreview');
    const pgPrevEl = document.getElementById('pgPmLivePreview');

    const postPatterns = {
      blogger_clean: '/{year}/{month}/{slug}',
      blogger: '/{year}/{month}/{slug}.html',
      ymd_clean: '/{year}/{month}/{day}/{slug}',
      ymd: '/{year}/{month}/{day}/{slug}.html',
      slug: '/{slug}',
      slug_html: '/{slug}.html',
      post_id: '/post/{id}'
    };
    const pagePatterns = {
      blogger: '/p/{slug}.html',
      p_clean: '/p/{slug}',
      sayfa_clean: '/sayfa/{slug}',
      root_html: '/{slug}.html',
      root_clean: '/{slug}'
    };

    const formatPreviewUrl = (samplePath) => {
      const originRoot = (state.baseUrl || location.origin).replace(/\/$/, '');
      const hasCustomDom = !!(s.canonical_domain && !/^(localhost|127\.0\.0\.1|0\.0\.0\.0|\[::1\]|192\.168\.|10\.)/i.test(location.hostname || ''));
      const blogSub = (parseInt(b.is_primary, 10) || hasCustomDom) ? '' : '/' + (b.slug || '');
      const cleanPath = samplePath.replace(/^\/+/, '');
      return originRoot + blogSub + '/' + cleanPath;
    };

    const updatePmPreviews = () => {
      const now = new Date();
      const yyyy = String(now.getFullYear());
      const mm = String(now.getMonth() + 1).padStart(2, '0');
      const dd = String(now.getDate()).padStart(2, '0');
      const postRad = modalBody.querySelector('input[name="pmStruct"]:checked');
      const pMode = postRad ? postRad.value : 'blogger_clean';
      let pPat = pMode === 'custom' ? (pmCustomIn.value.trim() || '/{year}/{month}/{slug}') : (postPatterns[pMode] || '/{year}/{month}/{slug}');
      if (!pPat.startsWith('/')) pPat = '/' + pPat;
      const pSample = pPat
        .replace(/\{year\}/gi, yyyy)
        .replace(/\{month\}/gi, mm)
        .replace(/\{day\}/gi, dd)
        .replace(/\{category\}/gi, 'teknoloji')
        .replace(/\{slug\}/gi, 'ornek-yayin')
        .replace(/\{id\}/gi, '123');
      if (pmPrevEl) pmPrevEl.textContent = formatPreviewUrl(pSample);

      const pageRad = modalBody.querySelector('input[name="pgPmStruct"]:checked');
      const gMode = pageRad ? pageRad.value : 'p_clean';
      let gPat = gMode === 'custom' ? (pgCustomIn.value.trim() || '/p/{slug}') : (pagePatterns[gMode] || '/p/{slug}');
      if (!gPat.startsWith('/')) gPat = '/' + gPat;
      const gSample = gPat
        .replace(/\{slug\}/gi, 'hakkinda')
        .replace(/\{id\}/gi, '5');
      if (pgPrevEl) pgPrevEl.textContent = formatPreviewUrl(gSample);
    };

    tPost.onclick = () => { tPost.classList.add('active'); tPage.classList.remove('active'); pPost.style.display = 'block'; pPage.style.display = 'none'; };
    tPage.onclick = () => { tPage.classList.add('active'); tPost.classList.remove('active'); pPage.style.display = 'block'; pPost.style.display = 'none'; };
    modalBody.querySelectorAll('input[name="pmStruct"], input[name="pgPmStruct"]').forEach((r) => { r.onchange = updatePmPreviews; });
    pmCustomIn.onfocus = pmCustomIn.oninput = () => {
      const cr = modalBody.querySelector('input[name="pmStruct"][value="custom"]');
      if (cr) cr.checked = true;
      updatePmPreviews();
    };
    pgCustomIn.onfocus = pgCustomIn.oninput = () => {
      const cr = modalBody.querySelector('input[name="pgPmStruct"][value="custom"]');
      if (cr) cr.checked = true;
      updatePmPreviews();
    };
    modalBody.querySelectorAll('[data-pm-tag]').forEach((btn) => {
      btn.onclick = () => {
        const tag = btn.dataset.pmTag;
        const cur = pmCustomIn.value.trim();
        pmCustomIn.value = (cur ? cur.replace(/\/+$/, '') : '') + '/' + tag;
        const cr = modalBody.querySelector('input[name="pmStruct"][value="custom"]');
        if (cr) cr.checked = true;
        pmCustomIn.focus();
        updatePmPreviews();
      };
    });
    modalBody.querySelectorAll('[data-pg-tag]').forEach((btn) => {
      btn.onclick = () => {
        const tag = btn.dataset.pgTag;
        const cur = pgCustomIn.value.trim();
        pgCustomIn.value = (cur ? cur.replace(/\/+$/, '') : '') + '/' + tag;
        const cr = modalBody.querySelector('input[name="pgPmStruct"][value="custom"]');
        if (cr) cr.checked = true;
        pgCustomIn.focus();
        updatePmPreviews();
      };
    });
    updatePmPreviews();

    document.getElementById('pmCancel').onclick = closeModal;
    document.getElementById('pmSave').onclick = async () => {
      try {
        const postRad = modalBody.querySelector('input[name="pmStruct"]:checked');
        const pageRad = modalBody.querySelector('input[name="pgPmStruct"]:checked');
        const res = await apiPost('save_settings', {
          settings: {
            permalink_structure: postRad ? postRad.value : 'blogger_clean',
            permalink_custom_pattern: pmCustomIn.value.trim() || '/{year}/{month}/{slug}',
            page_permalink_structure: pageRad ? pageRad.value : 'p_clean',
            page_permalink_custom_pattern: pgCustomIn.value.trim() || '/p/{slug}',
            pretty_urls: 'on'
          }
        });
        state.blog = res.blog;
        if (res.base_url) state.baseUrl = res.base_url;
        closeModal();
        const cleanedTxt = res.cleaned_bridges > 0 ? ` (${res.cleaned_bridges} eski bağlantı temizlendi)` : '';
        toast('Kalıcı bağlantı ayarları kaydedildi ve URL köprüleri güncellendi!' + cleanedTxt);
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openImporterModal(onDone = null) {
    openModal({
      title: 'İçerik İçe Aktarma — RSS ve Farklı Platformlar',
      wide: true,
      bodyHtml: `
        <div class="tab-bar">
          <button type="button" class="tab-btn active" id="impTabRss">RSS / Atom URL'den Aktar</button>
          <button type="button" class="tab-btn" id="impTabFile">Dosyadan Aktar</button>
        </div>

        <div id="impPaneRss">
          <div class="field">
            <label>Blogger, Substack veya RSS / Atom URL</label>
            <input type="url" id="impRssUrl" placeholder="https://ornekblog.blogspot.com">
          </div>
          <div class="field">
            <label class="choice-row"><input type="checkbox" id="impAllFeed" checked><span><strong>Feed'in tamamını içe aktar</strong> · tüm yayınlar</span></label>
            <label class="choice-row"><input type="checkbox" id="impIncludePages" checked><span>Blogger sabit sayfalarını da aktar</span></label>
          </div>
          <div class="field" id="impLimitWrap" style="display:none;">
            <label>Aktarılacak Maksimum Yazı Sayısı</label>
            <input type="number" min="1" max="5000" id="impRssLimit" value="50">
          </div>
        </div>

        <div id="impPaneFile" style="display:none;">
          <p style="margin-top:0;color:var(--muted);font-size:13px;">Desteklenen platform dosyaları: <strong>Google Blogger XML</strong>, <strong>WordPress WXR XML</strong>, <strong>Substack (.zip / .csv)</strong>, <strong>Ghost / Medium JSON</strong>, <strong>Markdown .md</strong> ve <strong>HTML</strong>.</p>
          <div class="field">
            <label>Yedek veya İçerik Dosyası Seçin</label>
            <input type="file" id="impContentFile" accept=".xml,.rss,.atom,.json,.md,.markdown,.html,.htm,.zip,.csv">
          </div>
        </div>

        <div class="color-grid" style="margin-top:10px;">
          <div class="field">
            <label>Aktarım Durumu</label>
            <select id="impStatus">
              <option value="published">Doğrudan Yayınla</option>
              <option value="unlisted">Liste Dışı Kaydet</option>
              <option value="draft">Taslak Olarak Kaydet</option>
            </select>
          </div>
          <div class="field">
            <label>Ek Kategori — İsteğe bağlı</label>
            <input type="text" id="impExtraLabel" placeholder="Örn: İçe Aktarılan">
          </div>
        </div>
        <div class="field">
          <label class="choice-row"><input type="checkbox" id="impSkipDup" checked><span>Aynı başlıktaki mevcut yazıları atla</span></label>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="impCancel">İptal</button><button class="btn-orange" id="impRunBtn">İçe Aktarmayı Başlat</button>`
    });

    let activeTab = 'rss';
    const tRss = document.getElementById('impTabRss');
    const tFile = document.getElementById('impTabFile');
    const pRss = document.getElementById('impPaneRss');
    const pFile = document.getElementById('impPaneFile');
    tRss.onclick = () => { activeTab = 'rss'; tRss.classList.add('active'); tFile.classList.remove('active'); pRss.style.display = 'block'; pFile.style.display = 'none'; };
    tFile.onclick = () => { activeTab = 'file'; tFile.classList.add('active'); tRss.classList.remove('active'); pFile.style.display = 'block'; pRss.style.display = 'none'; };
    const impAllChk = document.getElementById('impAllFeed');
    const impLimitWrap = document.getElementById('impLimitWrap');
    if (impAllChk && impLimitWrap) {
      impAllChk.onchange = () => { impLimitWrap.style.display = impAllChk.checked ? 'none' : 'block'; };
    }

    document.getElementById('impCancel').onclick = closeModal;
    document.getElementById('impRunBtn').onclick = async () => {
      const btn = document.getElementById('impRunBtn');
      const status = document.getElementById('impStatus').value;
      const extraLabel = document.getElementById('impExtraLabel').value.trim();
      const skipDup = document.getElementById('impSkipDup').checked ? 1 : 0;
      btn.disabled = true;
      btn.textContent = 'Aktarılıyor...';
      try {
        let res;
        if (activeTab === 'rss') {
          const url = document.getElementById('impRssUrl').value.trim();
          const importAll = document.getElementById('impAllFeed').checked ? 1 : 0;
          const includePages = document.getElementById('impIncludePages').checked ? 1 : 0;
          const limit = parseInt(document.getElementById('impRssLimit').value, 10) || 50;
          res = await apiPost('import_rss_url', { feed_url: url, status, extra_label: extraLabel, skip_duplicates: skipDup, import_all: importAll, include_pages: includePages, limit });
        } else {
          const fileEl = document.getElementById('impContentFile');
          if (!fileEl.files || !fileEl.files[0]) throw new Error('Lütfen bir dosya seçin.');
          const fd = new FormData();
          fd.append('file', fileEl.files[0]);
          fd.append('status', status);
          fd.append('extra_label', extraLabel);
          fd.append('skip_duplicates', String(skipDup));
          res = await apiPost('import_blog_xml', fd, true);
        }
        closeModal();
        toast(`Aktarım tamamlandı: ${res.posts || 0} yayın, ${res.pages || 0} sayfa${res.skipped ? `, ${res.skipped} atlandı` : ''}!`);
        if (typeof onDone === 'function') onDone();
      } catch (err) {
        toast('İçe aktarma hatası: ' + err.message);
        btn.disabled = false;
        btn.textContent = 'İçe Aktarmayı Başlat';
      }
    };
  }

  function openRssModal() {
    const s = state.blog.settings_arr || {};
    const curPath = s.rss_custom_path || '/rss';
    const curMode = s.feed_mode || 'full';
    const curFmt = s.rss_default_format || 'rss';
    const curFooter = s.rss_footer_text || '';
    const blogBaseClean = (state.blogUrl || '/').replace(/\/$/, '');
    const presets = ['/rss', '/rss.xml', '/feeds/posts/default', '/atom.xml', '/feed'];
    const isPreset = presets.includes(curPath);

    openModal({
      title: 'Site Feed ve RSS Yapılandırması',
      wide: true,
      bodyHtml: `
        <div class="field">
          <label>RSS URL Yolu Seçeneği</label>
          <label class="choice-row"><input type="radio" name="rssPreset" value="/rss" ${curPath === '/rss' ? 'checked' : ''}><span><strong>Varsayılan RSS</strong> <code>/rss</code></span></label>
          <label class="choice-row"><input type="radio" name="rssPreset" value="/rss.xml" ${curPath === '/rss.xml' ? 'checked' : ''}><span><strong>RSS XML Dosyası</strong> <code>/rss.xml</code></span></label>
          <label class="choice-row"><input type="radio" name="rssPreset" value="/feeds/posts/default" ${curPath === '/feeds/posts/default' ? 'checked' : ''}><span><strong>Blogger Klasik Akış</strong> <code>/feeds/posts/default</code></span></label>
          <label class="choice-row"><input type="radio" name="rssPreset" value="/atom.xml" ${curPath === '/atom.xml' ? 'checked' : ''}><span><strong>Atom XML Dosyası</strong> <code>/atom.xml</code></span></label>
          <label class="choice-row"><input type="radio" name="rssPreset" value="/feed" ${curPath === '/feed' ? 'checked' : ''}><span><strong>Kısa Feed</strong> <code>/feed</code></span></label>
          <label class="choice-row"><input type="radio" name="rssPreset" value="custom" ${!isPreset ? 'checked' : ''}><span><strong>Özel URL Yolu</strong></span></label>
        </div>
        <div class="field">
          <label>Özel RSS Yolu</label>
          <input type="text" id="rssPathInput" value="${esc(curPath)}" placeholder="/besleme veya /haberler.xml">
          <small style="color:var(--muted);display:block;margin-top:4px;">Aktif adres: <a id="rssLiveLink" href="${esc(blogBaseClean + curPath)}" target="_blank">${esc(blogBaseClean + curPath)}</a> · Tüm yayınlanmış yazılar sınırsız olarak akışta yer alır.</small>
        </div>
        <div class="color-grid">
          <div class="field">
            <label>Akış İçerik Modu</label>
            <select id="rssModeSel">
              <option value="full" ${curMode === 'full' ? 'selected' : ''}>Tam içerik</option>
              <option value="short" ${curMode === 'short' ? 'selected' : ''}>Kısa özet</option>
              <option value="none" ${curMode === 'none' ? 'selected' : ''}>Kapalı</option>
            </select>
          </div>
          <div class="field">
            <label>Varsayılan Biçim</label>
            <select id="rssFmtSel">
              <option value="rss" ${curFmt !== 'atom' ? 'selected' : ''}>RSS 2.0</option>
              <option value="atom" ${curFmt === 'atom' ? 'selected' : ''}>Atom 1.0</option>
            </select>
          </div>
        </div>
        <div class="field">
          <label>Yayın Altbilgisi</label>
          <input type="text" id="rssFooterInput" value="${esc(curFooter)}" placeholder="Her RSS öğesinin sonuna eklenir">
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="rssCancel">İptal</button><button class="btn-orange" id="rssSave">Kaydet</button>`
    });
    const pathIn = document.getElementById('rssPathInput');
    const liveLk = document.getElementById('rssLiveLink');
    const updateRssPreview = () => {
      const p = '/' + (pathIn.value.trim().replace(/^\/+/, '') || 'rss');
      liveLk.href = blogBaseClean + p;
      liveLk.textContent = blogBaseClean + p;
    };
    modalBody.querySelectorAll('input[name="rssPreset"]').forEach((rad) => {
      rad.onchange = () => {
        if (rad.value !== 'custom') {
          pathIn.value = rad.value;
          updateRssPreview();
        } else {
          pathIn.focus();
        }
      };
    });
    pathIn.oninput = () => {
      const custRad = modalBody.querySelector('input[name="rssPreset"][value="custom"]');
      if (custRad && !presets.includes(pathIn.value.trim())) custRad.checked = true;
      updateRssPreview();
    };
    document.getElementById('rssCancel').onclick = closeModal;
    document.getElementById('rssSave').onclick = async () => {
      try {
        const selRad = modalBody.querySelector('input[name="rssPreset"]:checked');
        let p = (selRad && selRad.value !== 'custom') ? selRad.value : pathIn.value.trim();
        if (!p) p = '/rss';
        if (!p.startsWith('/')) p = '/' + p;
        const res = await apiPost('save_settings', {
          settings: {
            rss_custom_path: p,
            feed_mode: document.getElementById('rssModeSel').value,
            rss_default_format: document.getElementById('rssFmtSel').value,
            rss_footer_text: document.getElementById('rssFooterInput').value.trim()
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('RSS ayarları kaydedildi ve dosyalar güncellendi!');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function getPermalinkPreviewLabel(s) {
    const mode = s.permalink_structure || 'blogger_clean';
    const customPat = (s.permalink_custom_pattern || '/{year}/{month}/{slug}').replace(/^\/+/, '');
    const map = {
      blogger_clean: 'Blogger Uzantısız — /2026/12/yayin-basligi',
      blogger: 'Blogger Klasik HTML — /2026/12/yayin-basligi.html',
      ymd_clean: 'Yıl / Ay / Gün Uzantısız — /2026/12/01/yayin-basligi',
      ymd: 'Yıl / Ay / Gün HTML — /2026/12/01/yayin-basligi.html',
      slug: 'Sade Yazı Adı — /yayin-basligi',
      slug_html: 'Kısa HTML — /yayin-basligi.html',
      post_id: 'Sayısal Kimlik — /post/123',
      custom: 'Özel Şablon — /' + customPat
    };
    return map[mode] || map.blogger_clean;
  }

  function openSmtpModal() {
    const s = state.blog.settings_arr || {};
    openModal({
      title: 'E-posta ve SMTP Ayarları',
      wide: true,
      bodyHtml: `
        <div class="color-grid">
          <div class="field">
            <label>Gönderim Yöntemi</label>
            <select id="smtpDriver">
              <option value="smtp" ${(s.mail_driver || 'smtp') === 'smtp' ? 'selected' : ''}>Hosting SMTP Sunucusu</option>
              <option value="mail" ${s.mail_driver === 'mail' ? 'selected' : ''}>PHP mail Fonksiyonu</option>
            </select>
          </div>
          <div class="field">
            <label>Şifreleme</label>
            <select id="smtpEnc">
              <option value="tls" ${(s.smtp_encryption || 'tls') === 'tls' ? 'selected' : ''}>TLS / STARTTLS — Port 587</option>
              <option value="ssl" ${s.smtp_encryption === 'ssl' ? 'selected' : ''}>SSL / SMTPS — Port 465</option>
              <option value="none" ${s.smtp_encryption === 'none' ? 'selected' : ''}>Şifrelemesiz — Port 25</option>
            </select>
          </div>
          <div class="field"><label>SMTP Sunucusu</label><input type="text" id="smtpHost" value="${esc(s.smtp_host || '')}" placeholder="mail.siteniz.com"></div>
          <div class="field"><label>SMTP Portu</label><input type="number" id="smtpPort" value="${esc(s.smtp_port || 587)}"></div>
          <div class="field"><label>SMTP Kullanıcı Adı</label><input type="text" id="smtpUser" value="${esc(s.smtp_user || '')}" placeholder="bilgi@siteniz.com"></div>
          <div class="field"><label>SMTP Şifresi</label><input type="password" id="smtpPass" value="${esc(s.smtp_pass || '')}" placeholder="••••••••"></div>
          <div class="field"><label>Gönderen Adı</label><input type="text" id="mailFromName" value="${esc(s.mail_from_name || state.blog.title)}"></div>
          <div class="field"><label>Gönderen E-posta</label><input type="email" id="mailFromEmail" value="${esc(s.mail_from_email || '')}" placeholder="bilgi@siteniz.com"></div>
        </div>
        <div style="border-top:1px solid var(--border-light);padding-top:14px;margin-top:6px;display:flex;gap:8px;align-items:flex-end;">
          <div class="field" style="flex:1;margin-bottom:0;"><label>Test E-postası Alıcısı</label><input type="email" id="smtpTestTo" value="${esc(state.user ? state.user.email : '')}"></div>
          <button type="button" class="btn-outline" id="smtpTestBtn">${msIcon('send', 15)} Test Gönder</button>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="smtpCancel">İptal</button><button class="btn-orange" id="smtpSave">Ayarları Kaydet</button>`
    });
    const collectSmtp = () => ({
      mail_driver: document.getElementById('smtpDriver').value,
      smtp_encryption: document.getElementById('smtpEnc').value,
      smtp_host: document.getElementById('smtpHost').value.trim(),
      smtp_port: parseInt(document.getElementById('smtpPort').value, 10) || 587,
      smtp_user: document.getElementById('smtpUser').value.trim(),
      smtp_pass: document.getElementById('smtpPass').value,
      mail_from_name: document.getElementById('mailFromName').value.trim(),
      mail_from_email: document.getElementById('mailFromEmail').value.trim()
    });
    document.getElementById('smtpCancel').onclick = closeModal;
    document.getElementById('smtpSave').onclick = async () => {
      const res = await apiPost('save_settings', { settings: collectSmtp() });
      state.blog = res.blog;
      closeModal();
      toast('SMTP ve E-posta ayarları kaydedildi.');
      renderSettingsSection();
    };
    document.getElementById('smtpTestBtn').onclick = async () => {
      try {
        toast('Ayarlar kaydediliyor ve test e-postası gönderiliyor...');
        const saved = await apiPost('save_settings', { settings: collectSmtp() });
        state.blog = saved.blog;
        const testRes = await apiPost('test_smtp', { to: document.getElementById('smtpTestTo').value.trim() });
        toast(testRes.message || 'Test e-postası gönderildi!');
      } catch (err) {
        alert('Test E-postası Hatası:\n' + err.message);
      }
    };
  }

  async function openSubscribersModal() {
    const data = await apiGet('list_subscribers');
    const c = data.counts;
    const subProfileBase = (state.blogUrl || '/').replace(/\/$/, '') + '/?subscriber_profile=1';
    openModal({
      title: `E-posta Aboneleri · ${c.active} Aktif · ${c.pending} Bekleyen`,
      wide: true,
      bodyHtml: `
        <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;">
          <input type="email" id="newSubEmail" placeholder="Yeni abone e-postası ekle..." style="flex:1;min-width:190px;padding:8px 10px;border:1px solid #dadce0;border-radius:6px;">
          <button type="button" class="btn-orange btn-sm" id="addSubBtn">${msIcon('add', 16)} Ekle</button>
          <button type="button" class="btn-outline btn-sm" id="sendLatestSubBtn">${msIcon('send', 15)} Son Yayını Gönder</button>
          <a href="${esc(subProfileBase)}" target="_blank" class="btn-outline btn-sm" style="text-decoration:none;">${msIcon('person', 15)} Abone Profil Sayfası</a>
        </div>
        <div style="max-height:360px;overflow-y:auto;">
          ${data.subscribers.length === 0 ? '<p style="color:var(--muted);text-align:center;padding:24px;">Henüz e-posta abonesi yok.</p>' : data.subscribers.map((sub) => `
            <div class="gadget-box">
              <div style="display:flex;align-items:center;gap:10px;min-width:0;flex:1;">
                ${renderAvatarCircleHtml(sub.display_name || sub.email, sub.avatar, 38)}
                <div class="gadget-meta">
                  <strong>${esc(sub.display_name || sub.email)}${sub.display_name ? ` <span style="font-weight:400;color:var(--muted);font-size:12px;">· ${esc(sub.email)}</span>` : ''}</strong>
                  <small>${sub.status === 'active' ? '✓ Aktif' : (sub.status === 'pending' ? '⏳ Onay bekliyor' : '✕ İptal edildi')} · ${esc(sub.created_at)}${sub.bio ? ' · ' + esc(sub.bio.slice(0, 60)) : ''}</small>
                </div>
              </div>
              <div class="gadget-btns">
                <button type="button" class="icon-btn sm" data-subedit="${sub.id}" title="Profili Düzenle">${msIcon('edit', 18)}</button>
                <button type="button" class="icon-btn sm danger" data-subdel="${sub.id}" title="Sil">${msIcon('delete', 18)}</button>
              </div>
            </div>
          `).join('')}
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="subClose">Kapat</button>`
    });
    document.getElementById('subClose').onclick = closeModal;
    document.getElementById('addSubBtn').onclick = async () => {
      try {
        await apiPost('add_subscriber', { email: document.getElementById('newSubEmail').value.trim() });
        toast('Abone eklendi.');
        openSubscribersModal();
      } catch (err) { toast(err.message); }
    };
    document.getElementById('sendLatestSubBtn').onclick = async () => {
      if (!confirm('En son yayınlanmış yazınız tüm aktif abonelere e-posta olarak gönderilsin mi?')) return;
      try {
        toast('E-postalar gönderiliyor...');
        const r = await apiPost('send_newsletter_latest', {});
        toast(`Gönderildi: ${r.sent} başarılı, ${r.failed} hatalı · ${r.title}`);
      } catch (err) { toast(err.message); }
    };
    modalBody.querySelectorAll('[data-subedit]').forEach((b) => {
      b.onclick = () => {
        const sub = data.subscribers.find((x) => parseInt(x.id, 10) === parseInt(b.dataset.subedit, 10));
        if (sub) openEditSubscriberModal(sub);
      };
    });
    modalBody.querySelectorAll('[data-subdel]').forEach((b) => {
      b.onclick = async () => {
        await apiPost('delete_subscriber', { id: parseInt(b.dataset.subdel, 10) });
        toast('Abone silindi.');
        openSubscribersModal();
      };
    });
  }

  function openEditSubscriberModal(sub) {
    openModal({
      title: 'Abone Profilini Düzenle',
      wide: true,
      bodyHtml: `
        <div class="profile-hero-card">
          <label class="profile-av-picker" for="spAdmFile" title="Profil fotoğrafı yükle">
            <div id="spAdmPrev">${renderAvatarCircleHtml(sub.display_name || sub.email, sub.avatar, 76)}</div>
            <span class="profile-av-cam">${msIcon('camera', 15)}</span>
          </label>
          <div class="profile-hero-info">
            <div class="profile-hero-name" id="spAdmLiveName">${esc(sub.display_name || 'İsimsiz Abone')} <span class="chip-label" style="background:#e6f4ea;color:#137333;">Abone</span></div>
            <div class="profile-hero-sub">${msIcon('mail', 15)} <span>${esc(sub.email)}</span></div>
            <div class="profile-photo-bar">
              <label class="profile-upload-btn" for="spAdmFile">${msIcon('upload', 15)} <span>Fotoğraf Yükle</span></label>
              <input type="file" id="spAdmFile" accept="image/*" style="display:none;">
              <button type="button" class="btn-outline btn-sm" id="spAdmClear">${msIcon('delete', 15)} Kaldır</button>
            </div>
            <div class="file-rename-box" id="spAdmRenameBox" style="display:none;">
              <div class="file-rename-col">
                <label for="spAdmCustomName">${msIcon('edit', 14)} <span>Kaydedilecek Dosya Adı</span></label>
                <div class="file-rename-input-row">
                  <input type="text" id="spAdmCustomName" placeholder="avatar">
                  <span class="file-ext-pill" id="spAdmExtPill">.png</span>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="profile-section-box">
          <div class="profile-section-head">${msIcon('badge', 16)} <span>Abone Profil Bilgileri</span></div>
          <div class="profile-section-body">
            <div class="color-grid">
              <div class="field"><label class="field-ico-label">${msIcon('person', 15)} Görünen Ad</label><input type="text" id="spAdmName" value="${esc(sub.display_name || '')}" placeholder="Yorumlarda görünecek ad"></div>
              <div class="field"><label class="field-ico-label">${msIcon('public', 15)} Web Sitesi</label><input type="url" id="spAdmWeb" value="${esc(sub.website || '')}" placeholder="https://..."></div>
            </div>
            <div class="field"><label class="field-ico-label">${msIcon('link', 15)} Avatar URL</label><input type="text" id="spAdmAv" value="${esc(sub.avatar || '')}" placeholder="https://... veya yukarıdan yükleyin"></div>
            <div class="field" style="margin-bottom:0;"><label class="field-ico-label">${msIcon('edit', 15)} Hakkında · Biyografi</label><textarea id="spAdmBio" rows="2" placeholder="Kısa biyografi...">${esc(sub.bio || '')}</textarea></div>
          </div>
        </div>
      `,
      footerHtml: `<button type="button" class="btn-outline" id="spAdmBack">← Aboneler</button><button type="button" class="btn-orange" id="spAdmSave">${msIcon('check', 16)} Profili Kaydet</button>`
    });
    const avIn = document.getElementById('spAdmAv');
    const nmIn = document.getElementById('spAdmName');
    const prev = document.getElementById('spAdmPrev');
    const liveNm = document.getElementById('spAdmLiveName');
    let pendingSpFile = null;
    let pendingSpPrevUrl = '';
    const refresh = () => {
      prev.innerHTML = renderAvatarCircleHtml(nmIn.value || sub.email, pendingSpPrevUrl || avIn.value.trim(), 76);
      liveNm.innerHTML = `${esc(nmIn.value.trim() || 'İsimsiz Abone')} <span class="chip-label" style="background:#e6f4ea;color:#137333;">Abone</span>`;
    };
    avIn.oninput = () => {
      pendingSpFile = null;
      pendingSpPrevUrl = '';
      const box = document.getElementById('spAdmRenameBox');
      if (box) box.style.display = 'none';
      const fIn = document.getElementById('spAdmFile');
      if (fIn) fIn.value = '';
      refresh();
    };
    nmIn.oninput = refresh;
    document.getElementById('spAdmClear').onclick = () => {
      pendingSpFile = null;
      pendingSpPrevUrl = '';
      const box = document.getElementById('spAdmRenameBox');
      if (box) box.style.display = 'none';
      const fIn = document.getElementById('spAdmFile');
      if (fIn) fIn.value = '';
      avIn.value = '';
      refresh();
    };
    document.getElementById('spAdmFile').onchange = (e) => {
      const f = e.target.files && e.target.files[0];
      const box = document.getElementById('spAdmRenameBox');
      if (!f) { pendingSpFile = null; pendingSpPrevUrl = ''; if (box) box.style.display = 'none'; refresh(); return; }
      pendingSpFile = f;
      pendingSpPrevUrl = URL.createObjectURL(f);
      const parts = splitFileName(f.name);
      const customIn = document.getElementById('spAdmCustomName');
      const extEl = document.getElementById('spAdmExtPill');
      if (customIn) customIn.value = parts.base;
      if (extEl) extEl.textContent = parts.ext || '';
      if (box) box.style.display = 'flex';
      refresh();
      if (customIn) { customIn.focus(); customIn.select(); }
    };
    document.getElementById('spAdmBack').onclick = openSubscribersModal;
    document.getElementById('spAdmSave').onclick = async () => {
      try {
        let avatarUrl = avIn.value.trim();
        if (pendingSpFile) {
          toast('Fotoğraf yükleniyor...');
          const customName = (document.getElementById('spAdmCustomName') || {}).value || '';
          const up = await uploadMediaWithName(pendingSpFile, customName);
          avatarUrl = up.url;
          pendingSpFile = null;
        }
        await apiPost('save_subscriber_profile', {
          id: sub.id,
          display_name: nmIn.value.trim(),
          avatar: avatarUrl,
          bio: document.getElementById('spAdmBio').value.trim(),
          website: document.getElementById('spAdmWeb').value.trim()
        });
        toast('Abone profili güncellendi!');
        openSubscribersModal();
      } catch (err) { toast(err.message); }
    };
  }

  async function openAiBotModal() {
    const s = state.blog.settings_arr || {};
    let stats = { total_blocked: 0, last_blocked_at: '', last_bot: '', by_bot: {} };
    let agents = [];
    try {
      const r = await apiGet('get_ai_bot_stats');
      stats = r.stats || stats;
      agents = r.agents || [];
    } catch (_) {}
    const enabled = !!parseInt(s.ai_bot_block || 0, 10);
    const mode = s.ai_bot_block_mode || 'robots_and_http';
    const customAgents = s.ai_bot_custom_agents || '';

    openModal({
      title: 'Yapay Zeka Bot Koruması',
      wide: true,
      bodyHtml: `
        <div class="ai-stat-grid">
          <div class="ai-stat-card">
            <small>Engellenen AI Bot İsteği</small>
            <strong>${stats.total_blocked}</strong>
          </div>
          <div class="ai-stat-card">
            <small>Son Engellenen Bot</small>
            <strong style="font-size:15px;">${stats.last_bot ? `${esc(stats.last_bot)} <span style="font-weight:400;font-size:11.5px;color:var(--muted);">· ${esc(stats.last_blocked_at)}</span>` : 'Henüz yok'}</strong>
          </div>
        </div>
        <div class="field">
          <label class="choice-row">
            <input type="checkbox" id="aiBlockEnabled" ${enabled ? 'checked' : ''}>
            <span><strong>Yapay Zeka Bot Engellemeyi Etkinleştir</strong><br><small style="color:var(--muted)"><code>robots.txt</code> kuralları, <code>X-Robots-Tag: noai, noimageai</code> HTTP başlığı ve meta etiketi ekler.</small></span>
          </label>
        </div>
        <div class="field">
          <label class="field-ico-label">${msIcon('shield', 15)} Koruma Modu</label>
          <select id="aiBlockMode">
            <option value="robots_and_http" ${mode !== 'robots_only' ? 'selected' : ''}>Tam Koruma — HTTP 403 Engelleme + robots.txt + noai Başlıkları · Önerilen</option>
            <option value="robots_only" ${mode === 'robots_only' ? 'selected' : ''}>Yalnızca robots.txt + noai Meta &amp; HTTP Başlıkları · 403 döndürmez</option>
          </select>
        </div>
        <div class="field">
          <label class="field-ico-label">${msIcon('code', 15)} Özel Engellenecek Bot Adları — İsteğe bağlı</label>
          <textarea id="aiCustomAgents" rows="2" placeholder="Her satıra veya virgülle ayırarak yazın: MyScraperBot, CustomAI">${esc(customAgents)}</textarea>
        </div>
        <div class="field" style="margin-bottom:0;">
          <label class="field-ico-label">${msIcon('smart_toy', 15)} Yerleşik Korunan AI Bot Listesi · ${agents.length} Bot</label>
          <div class="ai-bot-chips">
            ${agents.map((a) => `<span class="ai-bot-chip">${esc(a)}</span>`).join('')}
          </div>
        </div>
      `,
      footerHtml: `${stats.total_blocked > 0 ? '<button type="button" class="btn-outline" id="aiResetStats">Sayacı Sıfırla</button>' : ''}<button type="button" class="btn-outline" id="aiCancel">İptal</button><button type="button" class="btn-orange" id="aiSave">${msIcon('check', 16)} Kaydet</button>`
    });
    document.getElementById('aiCancel').onclick = closeModal;
    const resetBtn = document.getElementById('aiResetStats');
    if (resetBtn) {
      resetBtn.onclick = async () => {
        await apiPost('reset_ai_bot_stats', {});
        toast('AI bot sayacı sıfırlandı.');
        openAiBotModal();
      };
    }
    document.getElementById('aiSave').onclick = async () => {
      try {
        const res = await apiPost('save_settings', {
          settings: {
            ai_bot_block: document.getElementById('aiBlockEnabled').checked ? 1 : 0,
            ai_bot_block_mode: document.getElementById('aiBlockMode').value,
            ai_bot_custom_agents: document.getElementById('aiCustomAgents').value.trim()
          }
        });
        state.blog = res.blog;
        closeModal();
        toast('Yapay Zeka bot koruma ayarları kaydedildi!');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  function openLlmsModal() {
    const s = state.blog.settings_arr || {};
    const mode = s.llms_txt_mode || 'auto';
    const baseUrlClean = state.blogUrl.replace(/\/$/, '');
    openModal({
      title: 'llms.txt / lllm.txt Dosyası Yapılandırması',
      wide: true,
      bodyHtml: `
        <p style="margin-top:0;color:var(--muted);font-size:12.5px;">
          <a href="${esc(baseUrlClean)}/llms.txt" target="_blank"><code>/llms.txt</code></a> ·
          <a href="${esc(baseUrlClean)}/lllm.txt" target="_blank"><code>/lllm.txt</code></a>
        </p>
        <div class="field">
          <label>Oluşturma Modu</label>
          <select id="llmsMode">
            <option value="auto" ${mode === 'auto' ? 'selected' : ''}>Otomatik oluştur</option>
            <option value="custom" ${mode === 'custom' ? 'selected' : ''}>Özel içerik</option>
          </select>
        </div>
        <div class="field">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
            <label style="margin:0;">Özel llms.txt / lllm.txt İçeriği</label>
            <button type="button" class="btn-outline btn-sm" id="llmsAutoFillBtn">Otomatik Şablonu Doldur</button>
          </div>
          <textarea id="llmsContent" class="code-textarea" style="min-height:220px;" placeholder="# Blog Başlığı&#10;&#10;> Blog açıklaması...">${esc(s.custom_llms_txt || '')}</textarea>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="llmsCancel">İptal</button><button class="btn-orange" id="llmsSave">Kaydet</button>`
    });
    document.getElementById('llmsCancel').onclick = closeModal;
    document.getElementById('llmsAutoFillBtn').onclick = async () => {
      try {
        const res = await apiGet('generate_llms_preview');
        document.getElementById('llmsContent').value = res.content;
        document.getElementById('llmsMode').value = 'custom';
        toast('Otomatik şablon dolduruldu, düzenleyip kaydedebilirsiniz.');
      } catch (err) { toast(err.message); }
    };
    document.getElementById('llmsSave').onclick = async () => {
      const res = await apiPost('save_settings', {
        settings: {
          llms_txt_mode: document.getElementById('llmsMode').value,
          custom_llms_txt: document.getElementById('llmsContent').value
        }
      });
      state.blog = res.blog;
      closeModal();
      toast('llms.txt / lllm.txt ayarları kaydedildi!');
      renderSettingsSection();
    };
  }

  function renderAvatarCircleHtml(name, avatarUrl, size = 34) {
    const init = (String(name || 'B').trim().split(/\s+/).slice(0, 2).map((w) => w.charAt(0).toUpperCase()).join('')) || 'B';
    if (avatarUrl) {
      return `<span style="width:${size}px;height:${size}px;min-width:${size}px;border-radius:50%;overflow:hidden;display:inline-flex;align-items:center;justify-content:center;background:#ff5722;color:#fff;font-weight:600;font-size:${Math.round(size * 0.4)}px;"><img src="${esc(avatarUrl)}" alt="" style="width:100%;height:100%;object-fit:cover;display:block;"></span>`;
    }
    return `<span style="width:${size}px;height:${size}px;min-width:${size}px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#ff5722;color:#fff;font-weight:600;font-size:${Math.round(size * 0.4)}px;">${esc(init)}</span>`;
  }

  function syncTopbarUserUi(u) {
    if (!u) return;
    state.user = u;
    const init = (String(u.name || 'B').trim().split(/\s+/).slice(0, 2).map((w) => w.charAt(0).toUpperCase()).join('')) || 'B';
    const imgHtml = u.avatar
      ? `<img src="${esc(u.avatar)}" alt="${esc(u.name)}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">`
      : esc(init);
    const btn = document.getElementById('accountBtn');
    const lg = document.getElementById('accountAvatarLg');
    if (btn) { btn.innerHTML = imgHtml; btn.title = u.name || ''; }
    if (lg) lg.innerHTML = imgHtml;
    const nm = document.getElementById('accountMenuName');
    if (nm) {
      const isAdm = u.role === 'admin';
      nm.innerHTML = `${esc(u.name)} <span style="font-size:11px;font-weight:600;padding:1px 6px;border-radius:4px;background:${isAdm ? '#fce8e6;color:#c5221f' : '#e8f0fe;color:#1967d2'};margin-left:4px;">${isAdm ? 'Yönetici' : 'Yazar'}</span>`;
    }
  }

  function openMyProfileModal() {
    const u = state.user || {};
    openModal({
      title: 'Profilim ve Avatar',
      bodyHtml: `
        <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px;">
          <label class="profile-av-picker" for="mpAvatarFile" title="Fotoğraf seç" style="width:64px;height:64px;">
            <div id="mpAvatarPreview">${renderAvatarCircleHtml(u.name, u.avatar, 64)}</div>
            <span class="profile-av-cam">${msIcon('camera', 14)}</span>
          </label>
          <div style="display:flex;flex-direction:column;gap:8px;min-width:0;flex:1;">
            <strong id="mpLiveName" style="font-size:15px;display:flex;align-items:center;gap:6px;">${msIcon('person', 16)} <span>${esc(u.name || 'Kullanıcı')}</span></strong>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <label class="profile-upload-btn" for="mpAvatarFile">${msIcon('upload', 15)} <span>Fotoğraf Yükle</span></label>
              <input type="file" id="mpAvatarFile" accept="image/*" style="display:none;">
              <button type="button" class="btn-outline btn-sm" id="mpAvatarClear">${msIcon('delete', 15)} <span>Kaldır</span></button>
            </div>
          </div>
        </div>
        <div class="file-rename-box" id="mpAvatarRenameBox" style="display:none;margin-top:0;margin-bottom:14px;">
          <div class="file-rename-col">
            <label for="mpAvatarCustomName">${msIcon('edit', 14)} <span>Kaydedilecek Dosya Adı</span></label>
            <div class="file-rename-input-row">
              <input type="text" id="mpAvatarCustomName" placeholder="avatar">
              <span class="file-ext-pill" id="mpAvatarExtPill">.png</span>
            </div>
          </div>
        </div>
        <input type="hidden" id="mpAvatarUrl" value="${esc(u.avatar || '')}">
        <div class="field"><label class="field-ico-label" for="mpName">${msIcon('person', 16)} <span>Ad Soyad</span></label><input type="text" id="mpName" value="${esc(u.name || '')}" placeholder="Adınız Soyadınız"></div>
        <div class="field" style="margin-bottom:0;"><label class="field-ico-label" for="mpBio">${msIcon('badge', 16)} <span>Biyografi</span></label><textarea id="mpBio" rows="2" placeholder="Kısa biyografi...">${esc(u.bio || '')}</textarea></div>
      `,
      footerHtml: `<button class="btn-outline" id="mpCancel">${msIcon('close', 16)} İptal</button><button class="btn-orange" id="mpSave">${msIcon('check', 16)} Kaydet</button>`
    });
    const avUrlIn = document.getElementById('mpAvatarUrl');
    const avPrev = document.getElementById('mpAvatarPreview');
    const nameIn = document.getElementById('mpName');
    const liveNm = document.getElementById('mpLiveName');
    let pendingMpFile = null;
    let pendingMpPrevUrl = '';
    const refreshPrev = () => {
      avPrev.innerHTML = renderAvatarCircleHtml(nameIn.value || u.name, pendingMpPrevUrl || avUrlIn.value.trim(), 64);
      const liveSpan = liveNm ? liveNm.querySelector('span:last-child') : null;
      if (liveSpan) liveSpan.textContent = nameIn.value.trim() || u.name || 'Kullanıcı';
    };
    nameIn.oninput = refreshPrev;
    document.getElementById('mpAvatarClear').onclick = () => {
      pendingMpFile = null;
      pendingMpPrevUrl = '';
      const box = document.getElementById('mpAvatarRenameBox');
      if (box) box.style.display = 'none';
      const fIn = document.getElementById('mpAvatarFile');
      if (fIn) fIn.value = '';
      avUrlIn.value = '';
      refreshPrev();
    };
    document.getElementById('mpAvatarFile').onchange = (e) => {
      const f = e.target.files && e.target.files[0];
      const box = document.getElementById('mpAvatarRenameBox');
      if (!f) { pendingMpFile = null; pendingMpPrevUrl = ''; if (box) box.style.display = 'none'; refreshPrev(); return; }
      pendingMpFile = f;
      pendingMpPrevUrl = URL.createObjectURL(f);
      const parts = splitFileName(f.name);
      const customNameIn = document.getElementById('mpAvatarCustomName');
      const extEl = document.getElementById('mpAvatarExtPill');
      if (customNameIn) customNameIn.value = parts.base;
      if (extEl) extEl.textContent = parts.ext || '';
      if (box) box.style.display = 'flex';
      refreshPrev();
      if (customNameIn) { customNameIn.focus(); customNameIn.select(); }
    };
    document.getElementById('mpCancel').onclick = closeModal;
    document.getElementById('mpSave').onclick = async () => {
      try {
        let finalAvatar = avUrlIn.value.trim();
        if (pendingMpFile) {
          toast('Avatar yükleniyor...');
          const customName = (document.getElementById('mpAvatarCustomName') || {}).value || '';
          const up = await uploadMediaWithName(pendingMpFile, customName);
          finalAvatar = up.url;
          pendingMpFile = null;
        }
        const res = await apiPost('save_my_profile', {
          name: nameIn.value.trim(),
          avatar: finalAvatar,
          bio: document.getElementById('mpBio').value.trim()
        });
        if (res.user) syncTopbarUserUi(res.user);
        closeModal();
        toast('Profiliniz güncellendi!');
      } catch (err) { toast(err.message); }
    };
  }

  function openChangePasswordModal() {
    openModal({
      title: 'Şifre Değiştir',
      bodyHtml: `
        <div class="field"><label class="field-ico-label" for="cpCurPass">${msIcon('lock', 16)} <span>Mevcut Şifre</span></label><input type="password" id="cpCurPass" autocomplete="current-password" placeholder="Mevcut şifrenizi girin"></div>
        <div class="field"><label class="field-ico-label" for="cpNewPass">${msIcon('key', 16)} <span>Yeni Şifre</span></label><input type="password" id="cpNewPass" autocomplete="new-password" placeholder="En az 6 karakter"></div>
        <div class="field" style="margin-bottom:0;"><label class="field-ico-label" for="cpNewPass2">${msIcon('check', 16)} <span>Yeni Şifre Tekrar</span></label><input type="password" id="cpNewPass2" autocomplete="new-password" placeholder="Yeni şifrenizi tekrar girin"></div>
      `,
      footerHtml: `<button class="btn-outline" id="cpCancel">${msIcon('close', 16)} İptal</button><button class="btn-orange" id="cpSave">${msIcon('check', 16)} Güncelle</button>`
    });
    document.getElementById('cpCancel').onclick = closeModal;
    document.getElementById('cpSave').onclick = async () => {
      try {
        await apiPost('change_my_password', {
          current_password: document.getElementById('cpCurPass').value,
          new_password: document.getElementById('cpNewPass').value,
          confirm_password: document.getElementById('cpNewPass2').value
        });
        closeModal();
        toast('Şifreniz başarıyla güncellendi.');
      } catch (err) { toast(err.message); }
    };
  }

  async function openUsersModal() {
    const data = await apiGet('list_users');
    openModal({
      title: 'Blog Yöneticileri ve Yazarları',
      wide: true,
      bodyHtml: `
        <div style="margin-bottom:16px;">
          ${data.users.map((u) => `
            <div class="gadget-box">
              <div style="display:flex;align-items:center;gap:10px;min-width:0;flex:1;">
                ${renderAvatarCircleHtml(u.name, u.avatar, 38)}
                <div class="gadget-meta"><strong>${esc(u.name)} <span class="chip-label" style="background:${u.role === 'admin' ? '#fce8e6;color:#c5221f' : '#e8f0fe;color:#1967d2'};margin-left:4px;">${u.role === 'admin' ? 'Yönetici' : 'Yazar'}</span>${parseInt(u.totp_enabled || 0, 10) ? '<span class="chip-label" style="background:#e6f4ea;color:#137333;margin-left:4px;">2FA Aktif</span>' : ''}</strong><small>${esc(u.email)}</small></div>
              </div>
              <div class="gadget-btns">
                ${parseInt(u.totp_enabled || 0, 10) && u.id != state.user.id ? `<button class="icon-btn sm" data-ureset2fa="${u.id}" title="2FA korumasını sıfırla">${msIcon('lock', 17)}</button>` : ''}
                <button class="icon-btn sm" data-uedit="${u.id}" title="Düzenle">${msIcon('edit', 18)}</button>
                ${u.id != state.user.id ? `<button class="icon-btn sm danger" data-udel="${u.id}" title="Sil">${msIcon('delete', 18)}</button>` : ''}
              </div>
            </div>
          `).join('')}
        </div>

        <input type="hidden" id="uId" value="0">
        <div class="profile-section-box" style="margin-bottom:0;">
          <div class="profile-section-head">${msIcon('person', 16)} <span id="uFormTitle">Yeni Kullanıcı Ekle / Profil Düzenle</span></div>
          <div class="profile-section-body">
            <div class="profile-hero-card" style="margin-bottom:14px;">
              <label class="profile-av-picker" for="uAvatarFile" title="Avatar seç">
                <div id="uAvatarPreview">${renderAvatarCircleHtml('Y', '', 76)}</div>
                <span class="profile-av-cam">${msIcon('camera', 15)}</span>
              </label>
              <div class="profile-hero-info">
                <div class="profile-hero-name" style="font-size:14.5px;">Yazar Profil Fotoğrafı</div>
                <div class="profile-hero-sub">Yayınlarda ve yorumlarda görünür</div>
                <div class="profile-photo-bar">
                  <label class="profile-upload-btn" for="uAvatarFile">${msIcon('upload', 15)} <span>Fotoğraf Yükle</span></label>
                  <input type="file" id="uAvatarFile" accept="image/*" style="display:none;">
                  <button type="button" class="btn-outline btn-sm" id="uAvatarClear">${msIcon('delete', 15)} Temizle</button>
                </div>
                <div class="file-rename-box" id="uAvatarRenameBox" style="display:none;">
                  <div class="file-rename-col">
                    <label for="uAvatarCustomName">${msIcon('edit', 14)} <span>Kaydedilecek Dosya Adı</span></label>
                    <div class="file-rename-input-row">
                      <input type="text" id="uAvatarCustomName" placeholder="avatar">
                      <span class="file-ext-pill" id="uAvatarExtPill">.png</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <div class="field"><label class="field-ico-label">${msIcon('link', 15)} Avatar URL</label><input type="text" id="uAvatar" placeholder="https://... veya yukarıdan yükleyin"></div>
            <div class="color-grid">
              <div class="field"><label class="field-ico-label">${msIcon('person', 15)} Ad Soyad</label><input type="text" id="uName" placeholder="Ad Soyad"></div>
              <div class="field"><label class="field-ico-label">${msIcon('mail', 15)} E-posta</label><input type="email" id="uEmail" placeholder="ornek@alanadi.com"></div>
              <div class="field"><label class="field-ico-label">${msIcon('lock', 15)} Şifre — Güncellerken boş bırakılabilir</label><input type="password" id="uPass" placeholder="En az 6 karakter"></div>
              <div class="field"><label class="field-ico-label">${msIcon('shield', 15)} Yetki Rolü</label><select id="uRole"><option value="admin">Yönetici</option><option value="author">Yazar</option></select></div>
            </div>
            <div class="field" style="margin-bottom:0;"><label class="field-ico-label">${msIcon('edit', 15)} Biyografi</label><textarea id="uBio" rows="2" placeholder="Kısa yazar biyografisi..."></textarea></div>
          </div>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="uClose">Kapat</button><button class="btn-orange" id="uSave">${msIcon('check', 16)} Kullanıcıyı Kaydet</button>`
    });
    const uAvIn = document.getElementById('uAvatar');
    const uAvPrev = document.getElementById('uAvatarPreview');
    const uNameIn = document.getElementById('uName');
    let pendingUFile = null;
    let pendingUPrevUrl = '';
    const refreshUAv = () => { uAvPrev.innerHTML = renderAvatarCircleHtml(uNameIn.value || 'Y', pendingUPrevUrl || uAvIn.value.trim(), 76); };
    uAvIn.oninput = () => {
      pendingUFile = null;
      pendingUPrevUrl = '';
      const box = document.getElementById('uAvatarRenameBox');
      if (box) box.style.display = 'none';
      const fIn = document.getElementById('uAvatarFile');
      if (fIn) fIn.value = '';
      refreshUAv();
    };
    uNameIn.oninput = refreshUAv;
    document.getElementById('uAvatarClear').onclick = () => {
      pendingUFile = null;
      pendingUPrevUrl = '';
      const box = document.getElementById('uAvatarRenameBox');
      if (box) box.style.display = 'none';
      const fIn = document.getElementById('uAvatarFile');
      if (fIn) fIn.value = '';
      uAvIn.value = '';
      refreshUAv();
    };
    document.getElementById('uAvatarFile').onchange = (e) => {
      const f = e.target.files && e.target.files[0];
      const box = document.getElementById('uAvatarRenameBox');
      if (!f) { pendingUFile = null; pendingUPrevUrl = ''; if (box) box.style.display = 'none'; refreshUAv(); return; }
      pendingUFile = f;
      pendingUPrevUrl = URL.createObjectURL(f);
      const parts = splitFileName(f.name);
      const customIn = document.getElementById('uAvatarCustomName');
      const extEl = document.getElementById('uAvatarExtPill');
      if (customIn) customIn.value = parts.base;
      if (extEl) extEl.textContent = parts.ext || '';
      if (box) box.style.display = 'flex';
      refreshUAv();
      if (customIn) { customIn.focus(); customIn.select(); }
    };

    document.getElementById('uClose').onclick = closeModal;
    modalBody.querySelectorAll('[data-uedit]').forEach((b) => {
      b.onclick = () => {
        const u = data.users.find((x) => x.id == b.dataset.uedit);
        if (!u) return;
        document.getElementById('uId').value = u.id;
        uNameIn.value = u.name;
        document.getElementById('uEmail').value = u.email;
        document.getElementById('uRole').value = u.role;
        document.getElementById('uBio').value = u.bio || '';
        uAvIn.value = u.avatar || '';
        document.getElementById('uPass').value = '';
        pendingUFile = null;
        pendingUPrevUrl = '';
        const rBox = document.getElementById('uAvatarRenameBox');
        if (rBox) rBox.style.display = 'none';
        const fIn = document.getElementById('uAvatarFile');
        if (fIn) fIn.value = '';
        refreshUAv();
      };
    });
    modalBody.querySelectorAll('[data-ureset2fa]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Bu kullanıcının iki faktörlü doğrulaması sıfırlansın mı?')) return;
        await apiPost('admin_reset_user_2fa', { user_id: parseInt(b.dataset.ureset2fa, 10) });
        toast('Kullanıcının 2FA koruması sıfırlandı.');
        openUsersModal();
      };
    });
    modalBody.querySelectorAll('[data-udel]').forEach((b) => {
      b.onclick = async () => {
        if (!confirm('Kullanıcı silinsin mi?')) return;
        await apiPost('delete_user', { id: parseInt(b.dataset.udel, 10) });
        toast('Kullanıcı silindi.');
        openUsersModal();
      };
    });
    document.getElementById('uSave').onclick = async () => {
      try {
        let finalUAvatar = uAvIn.value.trim();
        if (pendingUFile) {
          toast('Avatar yükleniyor...');
          const customName = (document.getElementById('uAvatarCustomName') || {}).value || '';
          const up = await uploadMediaWithName(pendingUFile, customName);
          finalUAvatar = up.url;
          pendingUFile = null;
        }
        const res = await apiPost('save_user', {
          id: parseInt(document.getElementById('uId').value, 10),
          name: uNameIn.value,
          email: document.getElementById('uEmail').value,
          role: document.getElementById('uRole').value,
          avatar: finalUAvatar,
          bio: document.getElementById('uBio').value,
          password: document.getElementById('uPass').value
        });
        if (res.current_user) syncTopbarUserUi(res.current_user);
        toast('Kullanıcı kaydedildi.');
        openUsersModal();
      } catch (err) { toast(err.message); }
    };
  }

  async function openRedirectsModal(initialTab = 'redirects') {
    const data = await apiGet('list_redirects');
    const s = state.blog.settings_arr || {};
    const is404 = initialTab === '404';
    openModal({
      title: 'Özel 404 ve Yönlendirmeler',
      wide: true,
      bodyHtml: `
        <div class="tab-bar">
          <button type="button" class="tab-btn ${!is404 ? 'active' : ''}" id="rdTabList">Özel Yönlendirmeler · ${data.redirects.length}</button>
          <button type="button" class="tab-btn ${is404 ? 'active' : ''}" id="rdTab404">Özel 404 Mesajı</button>
        </div>
        <div id="rdPaneList" style="display:${!is404 ? 'block' : 'none'};">
          <div style="margin-bottom:16px;">
            ${data.redirects.length === 0 ? '<p style="color:var(--muted)">Henüz yönlendirme eklenmedi.</p>' : data.redirects.map((r) => `
              <div class="gadget-box">
                <div class="gadget-meta"><strong>${esc(r.from_path)} → ${esc(r.to_path)}</strong><small>${r.is_permanent ? '301 Kalıcı' : '302 Geçici'}</small></div>
                <button class="icon-btn sm" data-rdel="${r.id}">${msIcon('delete', 18)}</button>
              </div>
            `).join('')}
          </div>
          <div class="color-grid">
            <div class="field"><label>Başlangıç · Örn: /eski-sayfa</label><input type="text" id="rFrom" placeholder="/eski-url"></div>
            <div class="field"><label>Hedef · Örn: /p/yeni.html</label><input type="text" id="rTo" placeholder="/yeni-url"></div>
          </div>
          <div class="field" style="margin-bottom:0;"><label class="choice-row"><input type="checkbox" id="rPerm" checked><span>Kalıcı yönlendirme</span></label></div>
        </div>
        <div id="rdPane404" style="display:${is404 ? 'block' : 'none'};">
          <div class="field" style="margin-bottom:0;">
            <label>Özel 404 Sayfa Mesajı</label>
            <textarea id="rCustom404" rows="5" placeholder="Aradığınız sayfa bulunamadı...">${esc(s.custom_404 || '')}</textarea>
          </div>
        </div>
      `,
      footerHtml: `<button class="btn-outline" id="rClose">Kapat</button><button class="btn-orange" id="rAdd" style="display:${!is404 ? 'inline-flex' : 'none'};">Yönlendirme Ekle</button><button class="btn-orange" id="rSave404" style="display:${is404 ? 'inline-flex' : 'none'};">404 Mesajını Kaydet</button>`
    });
    const tList = document.getElementById('rdTabList');
    const t404 = document.getElementById('rdTab404');
    const pList = document.getElementById('rdPaneList');
    const p404 = document.getElementById('rdPane404');
    const addBtn = document.getElementById('rAdd');
    const save404Btn = document.getElementById('rSave404');
    tList.onclick = () => { tList.classList.add('active'); t404.classList.remove('active'); pList.style.display = 'block'; p404.style.display = 'none'; addBtn.style.display = 'inline-flex'; save404Btn.style.display = 'none'; };
    t404.onclick = () => { t404.classList.add('active'); tList.classList.remove('active'); p404.style.display = 'block'; pList.style.display = 'none'; save404Btn.style.display = 'inline-flex'; addBtn.style.display = 'none'; };
    document.getElementById('rClose').onclick = closeModal;
    modalBody.querySelectorAll('[data-rdel]').forEach((b) => {
      b.onclick = async () => {
        await apiPost('delete_redirect', { id: parseInt(b.dataset.rdel, 10) });
        toast('Yönlendirme silindi.');
        openRedirectsModal('redirects');
      };
    });
    addBtn.onclick = async () => {
      try {
        await apiPost('save_redirect', {
          from_path: document.getElementById('rFrom').value,
          to_path: document.getElementById('rTo').value,
          is_permanent: document.getElementById('rPerm').checked ? 1 : 0
        });
        toast('Yönlendirme eklendi.');
        openRedirectsModal('redirects');
      } catch (err) { toast(err.message); }
    };
    save404Btn.onclick = async () => {
      try {
        const res = await apiPost('save_settings', { settings: { custom_404: document.getElementById('rCustom404').value } });
        state.blog = res.blog;
        closeModal();
        toast('Özel 404 mesajı kaydedildi.');
        renderSettingsSection();
      } catch (err) { toast('Kaydetme hatası: ' + err.message); }
    };
  }

  // ==================== 8. READING LIST ====================
  async function renderReadingSection() {
    ws.innerHTML = '<div class="loading-state">Okuma listesi yükleniyor...</div>';
    try {
      const data = await apiGet('list_reading');
      const subs = data.subscriptions || [];
      const allItems = data.items || [];
      const activeSourceId = parseInt(state.readingSourceId || 0, 10) || 0;
      const validSource = subs.some((s) => parseInt(s.id, 10) === activeSourceId);
      const filterId = validSource ? activeSourceId : 0;
      state.readingSourceId = filterId;
      const items = filterId > 0
        ? allItems.filter((it) => parseInt(it.source_id || 0, 10) === filterId)
        : allItems;
      const hostOf = (u) => {
        try { return new URL(u).hostname.replace(/^www\./, ''); } catch (_) { return ''; }
      };

      ws.innerHTML = `
        <div class="section-toolbar reading-toolbar">
          <div class="toolbar-left">
            <h2 style="margin:0;font-weight:500;">Okuma Listesi</h2>
            ${subs.length > 0 ? `<span class="reading-count-pill">${subs.length} blog · ${allItems.length} yazı</span>` : ''}
          </div>
          <div class="toolbar-right">
            ${subs.length > 0 ? `<button type="button" class="btn-outline btn-sm" id="refreshReadingBtn" title="Beslemeleri yenile">${msIcon('sync', 16)}<span>Yenile</span></button>` : ''}
            <button type="button" class="btn-orange btn-sm" id="addFeedBtn">${msIcon('rss_feed', 16)}<span>Blog Takip Et</span></button>
          </div>
        </div>

        ${subs.length > 0 ? `
        <div class="card reading-sources-card">
          <div class="reading-sources-head">
            <span class="reading-sources-title">${msIcon('menu_book', 16)}<span>Takip Edilen Bloglar</span></span>
          </div>
          <div class="reading-sources-list">
            <button type="button" class="reading-source-chip ${filterId === 0 ? 'active' : ''}" data-rsrc="0">
              <span>Tümü</span>
              <small>${allItems.length}</small>
            </button>
            ${subs.map((s) => {
              const sid = parseInt(s.id, 10);
              const isAct = filterId === sid;
              const siteHref = s.site_url || s.feed_url || '#';
              const cnt = parseInt(s.item_count || 0, 10);
              return `
                <div class="reading-source-chip ${isAct ? 'active' : ''}">
                  <button type="button" class="reading-source-select" data-rsrc="${sid}" title="${esc(s.title)}">
                    ${msIcon('rss_feed', 14)}
                    <span class="reading-source-name">${esc(s.title)}</span>
                    <small>${cnt}</small>
                  </button>
                  <a class="reading-source-ext" href="${esc(siteHref)}" target="_blank" rel="noopener" title="Siteyi aç">${msIcon('open_in_new', 13)}</a>
                  <button type="button" class="reading-source-del" data-unsub="${sid}" title="Takipten çıkar" aria-label="Takipten çıkar">${msIcon('close', 14)}</button>
                </div>
              `;
            }).join('')}
          </div>
        </div>` : ''}

        <div class="reading-feed-list">
          ${items.length === 0 ? `
            <div class="card card-pad reading-empty">
              <div class="reading-empty-ico">${msIcon('menu_book', 36)}</div>
              <div class="reading-empty-title">${subs.length === 0 ? 'Henüz takip ettiğiniz bir blog yok' : 'Bu kaynakta henüz yayın bulunmuyor'}</div>
              <div class="reading-empty-sub">RSS veya Atom adresi ekleyerek sevdiğiniz blogların son yazılarını buradan takip edebilirsiniz.</div>
              ${subs.length === 0 ? `<button type="button" class="btn-orange btn-sm" id="addFeedEmptyBtn" style="margin-top:12px;">${msIcon('rss_feed', 16)}<span>İlk Blogu Takip Et</span></button>` : ''}
            </div>
          ` : items.map((it) => {
            const domain = hostOf(it.link || it.source_url || '');
            return `
              <article class="card reading-item-card">
                <div class="reading-item-meta">
                  <span class="reading-item-source">${msIcon('rss_feed', 13)}<span>${esc(it.source_title || 'Blog')}</span></span>
                  ${domain ? `<span class="reading-item-domain">${esc(domain)}</span>` : ''}
                  ${it.date ? `<span class="reading-item-date">${esc(it.date)}</span>` : ''}
                </div>
                <a class="reading-item-title" href="${esc(it.link)}" target="_blank" rel="noopener">
                  <span>${esc(it.title || 'Başlıksız')}</span>
                  ${msIcon('open_in_new', 15)}
                </a>
                ${it.summary ? `<p class="reading-item-summary">${esc(it.summary)}</p>` : ''}
              </article>
            `;
          }).join('')}
        </div>
      `;

      const openAddFeedModal = () => {
        openModal({
          title: 'Blog Takip Et',
          bodyHtml: `
            <div class="field"><label>RSS veya Atom Besleme URL'si</label><input type="url" id="rfUrl" placeholder="https://ornekblog.com/feeds/posts/default"></div>
            <div class="field" style="margin-bottom:0;"><label>Başlık — İsteğe bağlı</label><input type="text" id="rfTitle" placeholder="Otomatik alınır"></div>
          `,
          footerHtml: `<button class="btn-outline" id="rfCancel">İptal</button><button class="btn-orange" id="rfSave">Ekle</button>`
        });
        document.getElementById('rfCancel').onclick = closeModal;
        document.getElementById('rfSave').onclick = async () => {
          try {
            await apiPost('add_reading', {
              feed_url: document.getElementById('rfUrl').value.trim(),
              title: document.getElementById('rfTitle').value.trim()
            });
            closeModal();
            toast('Okuma listesine eklendi.');
            renderReadingSection();
          } catch (err) { toast(err.message); }
        };
      };
      const addFeedBtn = document.getElementById('addFeedBtn');
      if (addFeedBtn) addFeedBtn.onclick = openAddFeedModal;
      const addFeedEmptyBtn = document.getElementById('addFeedEmptyBtn');
      if (addFeedEmptyBtn) addFeedEmptyBtn.onclick = openAddFeedModal;

      const refBtn = document.getElementById('refreshReadingBtn');
      if (refBtn) {
        refBtn.onclick = async () => {
          refBtn.disabled = true;
          try {
            const r = await apiPost('refresh_reading', {});
            toast(`${r.refreshed || 0} besleme güncellendi.`);
            renderReadingSection();
          } catch (err) {
            refBtn.disabled = false;
            toast(err.message);
          }
        };
      }
      ws.querySelectorAll('[data-rsrc]').forEach((b) => {
        b.onclick = () => {
          state.readingSourceId = parseInt(b.dataset.rsrc, 10) || 0;
          renderReadingSection();
        };
      });
      ws.querySelectorAll('[data-unsub]').forEach((b) => {
        b.onclick = async (e) => {
          e.stopPropagation();
          if (!confirm('Bu blogu okuma listenizden çıkarmak istiyor musunuz?')) return;
          await apiPost('delete_reading', { id: parseInt(b.dataset.unsub, 10) });
          toast('Takipten çıkarıldı.');
          renderReadingSection();
        };
      });
    } catch (err) { ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`; }
  }

  // ==================== 9. TRASH (POSTS, PAGES, MEDIA, COMMENTS) ====================
  async function renderTrashSection(keepSearchFocus = false) {
    if (!keepSearchFocus) {
      ws.innerHTML = '<div class="loading-state">Çöp kutusu yükleniyor...</div>';
    }
    state.selectedTrash.clear();
    const activeTab = state.trashTab || 'all';
    const formatBytes = (b) => {
      const n = Number(b) || 0;
      if (n < 1024) return n + ' B';
      if (n < 1024 * 1024) return (n / 1024).toFixed(1).replace(/\.0$/, '') + ' KB';
      return (n / (1024 * 1024)).toFixed(2).replace(/\.00$/, '') + ' MB';
    };
    const kindMeta = {
      post: { label: 'Yayın', ico: 'article', cls: 'post' },
      page: { label: 'Sayfa', ico: 'description', cls: 'page' },
      media: { label: 'Dosya', ico: 'folder_file', cls: 'media' },
      comment: { label: 'Yorum', ico: 'comment', cls: 'comment' }
    };
    try {
      const data = await apiGet('list_trash', { tab: activeTab, q: state.trashSearch || '' });
      const counts = data.counts || { all: 0, posts: 0, pages: 0, media: 0, comments: 0 };
      const items = data.items || [];
      updateTrashBadge(counts.all || 0);

      const tabs = [
        ['all', 'Tümü', 'delete', counts.all || 0],
        ['posts', 'Yayınlar', 'article', counts.posts || 0],
        ['pages', 'Sayfalar', 'description', counts.pages || 0],
        ['media', 'Dosyalar', 'folder_file', counts.media || 0],
        ['comments', 'Yorumlar', 'comment', counts.comments || 0]
      ];
      const tabActiveCount = (tabs.find(([k]) => k === activeTab) || ['', '', '', 0])[3];

      ws.innerHTML = `
        <div class="section-toolbar trash-toolbar">
          <div class="toolbar-left">
            <h2 style="margin:0;font-weight:500;">Çöp Kutusu</h2>
            <span class="reading-count-pill">${counts.all || 0} öğe</span>
          </div>
          <div class="toolbar-right trash-toolbar-right">
            <input type="search" id="trashSearchInput" class="html-ed-search trash-search-in" value="${esc(state.trashSearch || '')}" placeholder="Çöp kutusunda ara...">
            ${tabActiveCount > 0 ? `<button type="button" class="btn-outline danger" id="trashEmptyBtn">${msIcon('delete', 16)} <span>${activeTab === 'all' ? 'Çöp Kutusunu Boşalt' : 'Bu Sekmeyi Boşalt'}</span></button>` : ''}
          </div>
        </div>

        <div class="trash-subbar">
          <div class="activity-filter-bar trash-filter-bar" style="margin-bottom:0;">
            ${tabs.map(([k, lbl, ico, cnt]) => `
              <button type="button" class="activity-pill ${activeTab === k ? 'active' : ''}" data-trash-tab="${k}" title="${esc(lbl)} (${cnt})" aria-label="${esc(lbl)} (${cnt})">
                ${msIcon(ico, 18)}
                ${cnt > 0 ? `<span class="pill-cnt-badge">${cnt > 99 ? '99+' : cnt}</span>` : ''}
              </button>
            `).join('')}
          </div>
          ${items.length > 0 ? `
            <label class="trash-select-all-pill">
              <input type="checkbox" id="trashSelectAllTop">
              <span>Tümünü seç (${items.length})</span>
            </label>
          ` : ''}
        </div>

        <div class="bulk-bar trash-bulk-bar" id="trashBulkBar" style="display:none;">
          <label class="bulk-bar-left" style="cursor:pointer;font-size:13px;">
            <input type="checkbox" id="trashSelectAll">
            <span><strong id="trashSelCount">0</strong> öğe seçildi</span>
          </label>
          <div class="trash-bulk-actions">
            <button type="button" class="btn-orange btn-sm" id="trashBulkRestoreBtn">${msIcon('restore_from_trash', 15)} <span>Geri Yükle</span></button>
            <button type="button" class="btn-outline btn-sm danger" id="trashBulkDeleteBtn">${msIcon('delete', 15)} <span>Kalıcı Sil</span></button>
          </div>
        </div>

        <div class="trash-list">
          ${items.length === 0 ? `
            <div class="card card-pad trash-empty-card">
              <div class="trash-empty-ico">${msIcon('delete', 40)}</div>
              <div class="trash-empty-title">${state.trashSearch ? 'Eşleşen silinmiş öğe bulunamadı' : 'Çöp kutusu boş'}</div>
              <div class="trash-empty-sub">${state.trashSearch ? 'Arama teriminizi değiştirip tekrar deneyin.' : 'Silinen yayınlar, sayfalar, dosyalar ve yorumlar burada listelenir.'}</div>
            </div>
          ` : `<div class="trash-list-card">${items.map((it) => {
            const km = kindMeta[it.kind] || kindMeta.post;
            const key = `${it.kind}:${it.id}`;
            const imgSrc = (it.kind === 'media' && it.is_image && it.preview_url) ? it.preview_url : (it.thumb || '');
            const thumbHtml = imgSrc
              ? `<div class="trash-thumb"><img src="${esc(imgSrc)}" alt="" loading="lazy" onerror="this.remove()">${msIcon(km.ico, 18)}</div>`
              : `<div class="trash-thumb">${msIcon(km.ico, 18)}</div>`;
            const metaParts = [km.label];
            if (it.kind === 'media' && it.file_size) metaParts.push(formatBytes(it.file_size));
            else if (it.meta) metaParts.push(it.meta);
            if (it.deleted_formatted || it.deleted_at) metaParts.push(it.deleted_formatted || it.deleted_at);
            return `
              <div class="trash-row" data-trash-key="${esc(key)}">
                <label class="trash-chk-wrap" title="Seç">
                  <input type="checkbox" class="trash-item-chk" value="${esc(key)}" data-kind="${esc(it.kind)}" data-id="${it.id}">
                </label>
                ${thumbHtml}
                <div class="trash-main">
                  <div class="trash-title">${esc(it.title || 'Başlıksız')}</div>
                  <div class="trash-meta">${esc(metaParts.join(' · '))}</div>
                </div>
                <div class="trash-actions">
                  <button type="button" class="icon-btn sm trash-restore-btn" data-trash-restore="${esc(key)}" data-kind="${esc(it.kind)}" data-id="${it.id}" title="Geri yükle" aria-label="Geri yükle">${msIcon('restore_from_trash', 18)}</button>
                  <button type="button" class="icon-btn sm danger trash-purge-btn" data-trash-purge="${esc(key)}" data-kind="${esc(it.kind)}" data-id="${it.id}" title="Kalıcı olarak sil" aria-label="Kalıcı olarak sil">${msIcon('delete', 18)}</button>
                </div>
              </div>
            `;
          }).join('')}</div>`}
        </div>
      `;

      ws.querySelectorAll('[data-trash-tab]').forEach((btn) => {
        btn.onclick = () => {
          state.trashTab = btn.dataset.trashTab;
          renderTrashSection();
        };
      });

      const searchIn = document.getElementById('trashSearchInput');
      if (searchIn) {
        if (keepSearchFocus) {
          searchIn.focus();
          const endPos = searchIn.value.length;
          try { searchIn.setSelectionRange(endPos, endPos); } catch (_) {}
        }
        let stTimer = null;
        searchIn.oninput = () => {
          clearTimeout(stTimer);
          stTimer = setTimeout(() => {
            state.trashSearch = searchIn.value.trim();
            renderTrashSection(true);
          }, 260);
        };
      }

      const bulkBar = document.getElementById('trashBulkBar');
      const selCountEl = document.getElementById('trashSelCount');
      const selAllChk = document.getElementById('trashSelectAll');
      const selAllTop = document.getElementById('trashSelectAllTop');
      const itemChks = Array.from(ws.querySelectorAll('.trash-item-chk'));

      const syncTrashBulk = () => {
        const n = state.selectedTrash.size;
        if (bulkBar) bulkBar.style.display = n > 0 ? 'flex' : 'none';
        if (selCountEl) selCountEl.textContent = String(n);
        const allChecked = itemChks.length > 0 && n === itemChks.length;
        if (selAllChk) selAllChk.checked = allChecked;
        if (selAllTop) selAllTop.checked = allChecked;
        itemChks.forEach((chk) => {
          const row = chk.closest('.trash-row');
          if (row) row.classList.toggle('selected', chk.checked);
        });
      };

      const toggleAllTrash = (checked) => {
        state.selectedTrash.clear();
        itemChks.forEach((chk) => {
          chk.checked = checked;
          if (checked) state.selectedTrash.add(chk.value);
        });
        syncTrashBulk();
      };

      itemChks.forEach((chk) => {
        chk.onchange = () => {
          if (chk.checked) state.selectedTrash.add(chk.value);
          else state.selectedTrash.delete(chk.value);
          syncTrashBulk();
        };
      });
      if (selAllChk) selAllChk.onchange = () => toggleAllTrash(selAllChk.checked);
      if (selAllTop) selAllTop.onchange = () => toggleAllTrash(selAllTop.checked);

      const selectedPayload = () => Array.from(state.selectedTrash).map((k) => {
        const [kind, id] = k.split(':');
        return { kind, id: parseInt(id, 10) };
      });

      const bulkRestoreBtn = document.getElementById('trashBulkRestoreBtn');
      if (bulkRestoreBtn) {
        bulkRestoreBtn.onclick = async () => {
          const payload = selectedPayload();
          if (!payload.length) return;
          try {
            const res = await apiPost('trash_restore', { items: payload });
            toast(`${res.restored || payload.length} öğe geri yüklendi.`);
            renderTrashSection();
          } catch (err) { toast(err.message); }
        };
      }

      const bulkDelBtn = document.getElementById('trashBulkDeleteBtn');
      if (bulkDelBtn) {
        bulkDelBtn.onclick = async () => {
          const payload = selectedPayload();
          if (!payload.length) return;
          if (!confirm(`${payload.length} öğeyi kalıcı olarak silmek istiyor musunuz? Bu işlem geri alınamaz.`)) return;
          try {
            const res = await apiPost('trash_delete_permanent', { items: payload });
            toast(`${res.deleted || payload.length} öğe kalıcı olarak silindi.`);
            renderTrashSection();
          } catch (err) { toast(err.message); }
        };
      }

      const emptyBtn = document.getElementById('trashEmptyBtn');
      if (emptyBtn) {
        emptyBtn.onclick = async () => {
          const msg = activeTab === 'all'
            ? 'Çöp kutusundaki TÜM öğeler kalıcı olarak silinsin mi? Bu işlem geri alınamaz.'
            : 'Bu sekmedeki tüm öğeler kalıcı olarak silinsin mi? Bu işlem geri alınamaz.';
          if (!confirm(msg)) return;
          try {
            const res = await apiPost('trash_empty', { tab: activeTab });
            toast(`${res.purged || 0} öğe kalıcı olarak silindi.`);
            renderTrashSection();
          } catch (err) { toast(err.message); }
        };
      }

      ws.querySelectorAll('[data-trash-restore]').forEach((btn) => {
        btn.onclick = async () => {
          try {
            await apiPost('trash_restore', { kind: btn.dataset.kind, id: parseInt(btn.dataset.id, 10) });
            toast('Öğe geri yüklendi.');
            renderTrashSection();
          } catch (err) { toast(err.message); }
        };
      });

      ws.querySelectorAll('[data-trash-purge]').forEach((btn) => {
        btn.onclick = async () => {
          if (!confirm('Bu öğe kalıcı olarak silinsin mi? Bu işlem geri alınamaz.')) return;
          try {
            await apiPost('trash_delete_permanent', { kind: btn.dataset.kind, id: parseInt(btn.dataset.id, 10) });
            toast('Öğe kalıcı olarak silindi.');
            renderTrashSection();
          } catch (err) { toast(err.message); }
        };
      });
    } catch (err) {
      ws.innerHTML = `<div class="card card-pad">${esc(err.message)}</div>`;
    }
  }

  bootstrap();
})();
