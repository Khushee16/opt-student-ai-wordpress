/**
 * OPT Student AI — pure date / deadline logic.
 * UMD: window.OptSALogic in the browser, module.exports in Node.
 * All dates are 'YYYY-MM-DD' strings; all arithmetic is UTC so local
 * time zones and daylight saving can never shift a day.
 * No DOM, no network, no personal data baked in.
 */
(function (root, factory) {
  'use strict';
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.OptSALogic = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var DAY_MS = 86400000;

  /** Parse 'YYYY-MM-DD' to a UTC Date, or null if missing/invalid. */
  function parseDate(iso) {
    if (!iso || typeof iso !== 'string') return null;
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso.trim());
    if (!m) return null;
    var y = +m[1], mo = +m[2], d = +m[3];
    var date = new Date(Date.UTC(y, mo - 1, d));
    // Reject overflow dates such as 2026-02-31.
    if (date.getUTCFullYear() !== y || date.getUTCMonth() !== mo - 1 || date.getUTCDate() !== d) return null;
    return date;
  }

  function toISO(date) {
    if (!date || isNaN(date.getTime())) return null;
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    return date.getUTCFullYear() + '-' + pad(date.getUTCMonth() + 1) + '-' + pad(date.getUTCDate());
  }

  function addDays(iso, n) {
    var d = parseDate(iso);
    if (!d) return null;
    return toISO(new Date(d.getTime() + (+n || 0) * DAY_MS));
  }

  /** Add calendar months, clamping to the end of a shorter month
   *  (e.g. 2026-01-31 + 1 month = 2026-02-28). */
  function addMonths(iso, n) {
    var d = parseDate(iso);
    if (!d) return null;
    var total = d.getUTCFullYear() * 12 + d.getUTCMonth() + (+n || 0);
    var year = Math.floor(total / 12);
    var month = ((total % 12) + 12) % 12;
    var lastDay = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    return toISO(new Date(Date.UTC(year, month, Math.min(d.getUTCDate(), lastDay))));
  }

  /** Whole days from a to b (b - a); negative if b is earlier. */
  function diffDays(a, b) {
    var da = parseDate(a), db = parseDate(b);
    if (!da || !db) return null;
    return Math.round((db.getTime() - da.getTime()) / DAY_MS);
  }

  function graceEnd(profile) {
    return profile && profile.opt_end ? addDays(profile.opt_end, 60) : null;
  }

  function travelExpiry(profile) {
    return profile && profile.travel_signature ? addMonths(profile.travel_signature, 6) : null;
  }

  /**
   * Unemployment days used.
   * Limit: 90 days initial OPT, 150 days STEM OPT in total (including
   * the initial period). Period is [opt_start, min(today, opt_end||today)],
   * both ends inclusive.
   * Qualifying employment decision: ONLY a job with hours_per_week >= 20
   * counts as employed. Missing, blank, 0, or <20 hours does NOT count,
   * because silently assuming a part-time/unknown job qualifies could
   * understate unemployment days. Job end_date is inclusive; a null/empty
   * end_date means the job runs to the period end. Overlaps are merged
   * and every job is clipped to the period.
   * Example: opt_start 2026-06-01, qualifying job from 2026-06-15 and
   * still current -> used = 14 (June 1..14).
   */
  function unemployment(profile, jobs, todayISO) {
    if (!profile || !parseDate(profile.opt_start) || !parseDate(todayISO)) return null;
    var limit = profile.opt_type === 'stem' ? 150 : 90;
    var start = profile.opt_start;
    var end = todayISO;
    if (parseDate(profile.opt_end) && diffDays(profile.opt_end, end) > 0) end = profile.opt_end;
    if (diffDays(start, end) < 0) return { used: 0, limit: limit, remaining: limit };

    var ranges = [];
    (jobs || []).forEach(function (job) {
      if (!job || !parseDate(job.start_date)) return;
      if (!(parseFloat(job.hours_per_week) >= 20)) return;
      var s = job.start_date;
      var e = parseDate(job.end_date) ? job.end_date : end;
      if (diffDays(s, start) > 0) s = start;
      if (diffDays(end, e) > 0) e = end;
      if (diffDays(s, e) >= 0) ranges.push([s, e]);
    });
    ranges.sort(function (a, b) { return a[0] < b[0] ? -1 : a[0] > b[0] ? 1 : 0; });

    var employed = 0, cur = null;
    ranges.forEach(function (r) {
      if (!cur) { cur = r.slice(); return; }
      // Merge overlapping or directly adjacent ranges.
      if (diffDays(cur[1], r[0]) <= 1) {
        if (diffDays(cur[1], r[1]) > 0) cur[1] = r[1];
      } else {
        employed += diffDays(cur[0], cur[1]) + 1;
        cur = r.slice();
      }
    });
    if (cur) employed += diffDays(cur[0], cur[1]) + 1;

    var total = diffDays(start, end) + 1;
    var used = Math.max(0, total - employed);
    return { used: used, limit: limit, remaining: Math.max(0, limit - used) };
  }

  /**
   * Deadlines, most urgent (earliest) first.
   * RULE: overdue deadlines are ALWAYS visible however old they are, and
   * overdue unreported reports are NEVER crowded out by the display cap.
   * Implementation: keep every overdue item, then add upcoming items in
   * date order until the total reaches `limit` (so the result may exceed
   * `limit` when there are many overdue items, by design). This can never
   * return empty while an unreported report exists.
   */
  function buildDeadlines(profile, reports, todayISO, limit) {
    profile = profile || {};
    limit = (typeof limit === 'number' && limit > 0) ? limit : 6;
    var items = [];

    (reports || []).forEach(function (r) {
      if (!r || r.reported_date || !parseDate(r.change_date)) return;
      items.push({
        id: 'report-' + (r.id != null ? r.id : r.change_date + '-' + (r.change_type || '')),
        kind: 'report',
        date: addDays(r.change_date, 10),
        actionable: true,
        reportId: r.id,
        changeType: r.change_type || 'other'
      });
    });

    var travel = travelExpiry(profile);
    if (travel) items.push({ id: 'travel-signature', kind: 'travel_signature', date: travel, actionable: false });
    if (parseDate(profile.opt_end)) {
      items.push({ id: 'opt-end', kind: 'opt_end', date: profile.opt_end, actionable: false });
      items.push({ id: 'grace-end', kind: 'grace_end', date: graceEnd(profile), actionable: false });
    }
    if (profile.opt_type === 'stem' && parseDate(profile.opt_start)) {
      [6, 12, 18, 24].forEach(function (months) {
        items.push({
          id: 'stem-validation-' + months,
          kind: 'stem_validation',
          date: addMonths(profile.opt_start, months),
          actionable: true,
          months: months
        });
      });
    }

    items = items.filter(function (i) { return !!parseDate(i.date); });
    items.sort(function (a, b) {
      if (a.date !== b.date) return a.date < b.date ? -1 : 1;
      return String(a.id) < String(b.id) ? -1 : 1;
    });

    var overdue = items.filter(function (i) { return diffDays(i.date, todayISO) > 0; });
    var upcoming = items.filter(function (i) { return diffDays(i.date, todayISO) <= 0; });
    var result = overdue.slice();
    for (var k = 0; k < upcoming.length && result.length < limit; k++) result.push(upcoming[k]);
    result.sort(function (a, b) { return a.date < b.date ? -1 : a.date > b.date ? 1 : 0; });
    return result;
  }

  return {
    parseDate: parseDate,
    toISO: toISO,
    addDays: addDays,
    addMonths: addMonths,
    diffDays: diffDays,
    unemployment: unemployment,
    buildDeadlines: buildDeadlines,
    graceEnd: graceEnd,
    travelExpiry: travelExpiry
  };
});
