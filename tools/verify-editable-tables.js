#!/usr/bin/env node
/**
 * verify-editable-tables.js — answers exactly one question: "is there a <table> in
 * resources/views that hasn't been marked either editable or explicitly read-only?"
 *
 * Every <table> tag in resources/views/**\/*.blade.php must carry ONE of:
 *   - data-editable                      -> wired by TableRowTools' declarative mechanism
 *                                            (see the docblock in public/js/inline-table-tools.js)
 *   - data-readonly-table="reason here"  -> intentionally not editable; the reason is
 *                                            required text (why: computed/aggregate rows,
 *                                            a log whose purpose is an audit trail, a
 *                                            filesystem listing with no DB row, etc.)
 * A <table> with NEITHER is reported as UNMARKED -- that's the "forgotten table" case this
 * script exists to catch before a user does (see admin/master-data, admin/catalog,
 * warehouse/stock-report -- all three were missed by manual per-page wiring and only found
 * because a user complained).
 *
 * For every data-editable table, this script also checks that EVERY <th> inside its
 * <thead> carries either data-field (editable column) or data-readonly (explicitly
 * excluded column, e.g. a computed "Stok" or a "No" row-number column) -- a <th> with
 * neither is flagged too, since that's the same "forgotten" failure at the column level.
 *
 * Usage: node tools/verify-editable-tables.js
 * Exit code: 0 if nothing is unmarked, 1 otherwise (usable as a CI gate).
 *
 * Known limitation: this is a plain text/regex scan, not an HTML or Blade parser -- it
 * cannot tell a real <table> tag apart from the literal text "<table>" appearing inside a
 * JS string/comment. False positives are rare and always safe to ignore (they show up as
 * an extra UNMARKED_TABLE at a line that isn't actually a table); false NEGATIVES (a real
 * table this script fails to see at all) are the case to worry about, and none are known.
 */
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');
const VIEWS_DIR = path.join(ROOT, 'resources', 'views');

function walk(dir, out) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            walk(full, out);
        } else if (entry.isFile() && entry.name.endsWith('.blade.php')) {
            out.push(full);
        }
    }
    return out;
}

function lineNumberAt(content, index) {
    return content.slice(0, index).split('\n').length;
}

function findMatchingClose(content, openTagEnd) {
    // No nested <table> in this codebase; first </table> after the opening tag is it.
    const closeIdx = content.indexOf('</table>', openTagEnd);
    return closeIdx === -1 ? content.length : closeIdx;
}

function checkFile(file, relPath, issues, stats) {
    const content = fs.readFileSync(file, 'utf8');
    const tableRe = /<table\b[\s\S]*?>/g;
    let match;
    while ((match = tableRe.exec(content)) !== null) {
        const tag = match[0];
        const line = lineNumberAt(content, match.index);
        stats.tablesFound++;

        const isEditable = /\bdata-editable\b/.test(tag);
        const readonlyMatch = tag.match(/\bdata-readonly-table\s*=\s*"([^"]*)"/);
        const isMarkedReadonly = !!readonlyMatch;

        if (!isEditable && !isMarkedReadonly) {
            issues.push({
                type: 'UNMARKED_TABLE',
                file: relPath,
                line,
                message: 'no data-editable and no data-readonly-table="..." -- table status unknown',
            });
            continue;
        }

        if (isMarkedReadonly && readonlyMatch[1].trim() === '') {
            issues.push({
                type: 'EMPTY_READONLY_REASON',
                file: relPath,
                line,
                message: 'data-readonly-table="" has no reason -- explain why it is not editable',
            });
        }

        if (isEditable) {
            stats.editableTables++;
            const closeIdx = findMatchingClose(content, match.index + tag.length);
            const tableBody = content.slice(match.index, closeIdx);
            const theadMatch = tableBody.match(/<thead\b[\s\S]*?<\/thead>/);
            if (!theadMatch) {
                issues.push({
                    type: 'NO_THEAD',
                    file: relPath,
                    line,
                    message: 'data-editable table has no <thead> to read column config from',
                });
                continue;
            }
            const thRe = /<th\b[\s\S]*?>/g;
            let thMatch;
            let thIndex = 0;
            while ((thMatch = thRe.exec(theadMatch[0])) !== null) {
                thIndex++;
                const thTag = thMatch[0];
                const hasField = /\bdata-field\s*=\s*"[^"]+"/.test(thTag);
                const hasReadonly = /\bdata-readonly\b/.test(thTag);
                if (!hasField && !hasReadonly) {
                    issues.push({
                        type: 'UNMARKED_COLUMN',
                        file: relPath,
                        line,
                        message: `<th> #${thIndex} in this table has neither data-field nor data-readonly`,
                    });
                }
            }
        } else {
            stats.readonlyTables++;
        }
    }
}

function main() {
    const files = walk(VIEWS_DIR, []);
    const issues = [];
    const stats = { tablesFound: 0, editableTables: 0, readonlyTables: 0 };

    for (const file of files) {
        const relPath = path.relative(ROOT, file);
        checkFile(file, relPath, issues, stats);
    }

    console.log(`Scanned ${files.length} .blade.php files, found ${stats.tablesFound} <table> tags.`);
    console.log(`  data-editable:       ${stats.editableTables}`);
    console.log(`  data-readonly-table: ${stats.readonlyTables}`);
    console.log(`  unmarked / issues:   ${issues.length}`);

    if (issues.length > 0) {
        console.log('\nIssues:');
        for (const issue of issues) {
            console.log(`  [${issue.type}] ${issue.file}:${issue.line} -- ${issue.message}`);
        }
        console.log(`\n${issues.length} issue(s) found. Every <table> needs data-editable or data-readonly-table="reason".`);
        process.exitCode = 1;
    } else {
        console.log('\nAll tables accounted for.');
        process.exitCode = 0;
    }
}

main();
