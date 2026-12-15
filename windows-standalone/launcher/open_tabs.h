/*  open_tabs.h
    Tabs to open again at the start of the standalone application (2026-12-15).
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).

    Reads the list written by www\php\open_tabs.php during the previous run (tmp\open_tabs.txt):
        O <id> <tab> <address>   a page was opened in a tab
        C <id> <date in ms>      it was closed
        E <date in ms>           the browser ended (written by BolProcessor.exe)
    Quitting closes every page, but the server may stop before it is told. A tab was therefore open at the end if
    its last page was never closed, or was closed with the last ones:
      - every page closed: within TABS_CLOSE_MS of the last closing;
      - some not closed: within TABS_END_MS of the end of the browser.
    Standard C only, so that it can be tested on any system.
*/
#ifndef OPEN_TABS_H
#define OPEN_TABS_H
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

#define TABS_MAX       40      /* tabs opened again */
#define TABS_URL       1024
#define TABS_CLOSE_MS  3000.
#define TABS_END_MS    5000.

typedef struct { char id[32]; char tab[32]; char url[TABS_URL]; double opened, closed; int order; } TabPage;

/* The address is put on the command line of the browser: only characters that need no quoting */
static int TabUrlOk(const char *url) {
	if(strncmp(url, "/php/", 5) != 0) return 0;
	for(const char *c = url; *c; c++)
		if(!((*c >= 'a' && *c <= 'z') || (*c >= 'A' && *c <= 'Z') || (*c >= '0' && *c <= '9') || strchr("/?=%._!*()'~-", *c))) return 0;
	return 1;
}

static int ComparePages(const void *a, const void *b) {
	const TabPage *p = (const TabPage*) a, *q = (const TabPage*) b;
	double x = atof(p->tab), y = atof(q->tab);
	if(x != y) return x < y ? -1 : 1;
	return p->order - q->order;
}

/* Addresses of the tabs to open again, in the order in which the tabs were created. Returns their number.
   exists(): 0 if the file or folder of the address no longer exists */
static int TabsToOpen(const char *text, char urls[][TABS_URL], int max, int (*exists)(const char *url)) {
	int size = 1, n = 0, found = 0, some_open = 0;
	double end = 0., last = 0.;
	if(text == NULL) return 0;
	for(const char *c = text; *c; c++) if(*c == '\n') size++;
	TabPage *pages = (TabPage*) calloc((size_t) size, sizeof(TabPage));
	if(pages == NULL) return 0;
	for(int pass = 0; pass < 2; pass++) {   /* a closing may be written before its opening */
		const char *line = text;
		while(line && *line) {
			TabPage p;
			char id[32];
			double date;
			memset(&p, 0, sizeof(p));
			if(pass == 0 && sscanf(line, "O %31s %31s %1023s", p.id, p.tab, p.url) == 3 && TabUrlOk(p.url)) {
				p.opened = atof(p.id);
				p.order = n;
				pages[n++] = p;
			}
			else if(pass == 0 && sscanf(line, "E %lf", &date) == 1) end = date;
			else if(pass == 1 && sscanf(line, "C %31s %lf", id, &date) == 2) {
				for(int i = 0; i < n; i++) if(strcmp(pages[i].id, id) == 0) pages[i].closed = date;
				if(date > last) last = date;
			}
			line = strchr(line, '\n');
			if(line) line++;
		}
	}
	/* Only the last page of each tab */
	for(int i = 0; i < n; i++)
		for(int j = 0; j < n; j++)
			if(j != i && strcmp(pages[i].tab, pages[j].tab) == 0
				&& (pages[j].opened > pages[i].opened || (pages[j].opened == pages[i].opened && j > i))) { pages[i].order = -1; break; }
	for(int i = 0; i < n; i++) if(pages[i].order >= 0 && pages[i].closed == 0.) some_open = 1;
	qsort(pages, (size_t) n, sizeof(TabPage), ComparePages);
	for(int i = 0; i < n && found < max; i++) {
		if(pages[i].order < 0) continue;
		if(pages[i].closed != 0.) {
			if(some_open && (end == 0. || pages[i].closed < end - TABS_END_MS)) continue;
			if(!some_open && pages[i].closed < last - TABS_CLOSE_MS) continue;
		}
		int twice = 0;
		for(int k = 0; k < found; k++) if(strcmp(urls[k], pages[i].url) == 0) twice = 1;
		if(twice || (exists != NULL && !exists(pages[i].url))) continue;
		strcpy(urls[found++], pages[i].url);
	}
	free(pages);
	return found;
}
#endif
