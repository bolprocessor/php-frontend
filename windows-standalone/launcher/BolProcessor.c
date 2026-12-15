/*  BolProcessor.c
    Standalone application of the Bol Processor on Windows (BolProcessor.exe), on the model of
    PHP Desktop (BolProcessor.app on MacOS): no MAMP or XAMPP to install.

    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), distributed under the BSD licence of the
    Bol Processor (License.txt at the root of the distribution): redistribution and use in source and
    binary forms, with or without modification, are permitted provided that the copyright notice and
    the licence are kept. THIS SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND.
    Apache httpd (Apache License 2.0) and PHP (PHP License 3.01), downloaded by build-standalone.sh,
    are distributed with their own licences in runtime\apache and runtime\php.

    Folder of the application (any folder the user can write to, e.g. %USERPROFILE%\BolProcessor):
        BolProcessor.exe       this program
        runtime\apache\        Apache httpd 2.4 for Windows (Apache Lounge), replaced by updates
        runtime\php\           PHP 8 thread-safe for Windows with its Apache module, replaced by updates
        runtime\conf\          httpd.conf.in and php.ini.in, templates of the files written at each start
        www\                   the Bol Processor (php\, ctests\, bp.exe...), filled by BolProcessorInstaller.exe
        logs\                  apache_error.log, php_errors.log, launcher.txt, httpd.pid (created here)
        tmp\                   PHP sessions and uploads (created here)
        profile\               browser profile of the application's windows (created here)

    What it does:
     1. Only one copy runs per folder: a second start opens one more window of the first.
     2. Ends an Apache of this folder left running (a crash of this program).
     3. Chooses a free port on 127.0.0.1 (the last one used if free, otherwise from 50000 on).
     4. Writes runtime\conf\httpd.conf and runtime\php\php.ini from their templates (@ROOT@, @PORT@, @TIMEZONE@).
     5. Starts Apache (mod_php) without a window, as the user, so that the interface finds the user's MIDI ports,
        audio and files exactly as with XAMPP on Windows. Apache is not reachable from other computers.
     6. Opens the interface in an ordinary window of Microsoft Edge (or Google Chrome) with a profile of its own, so that
        links with target="_blank" open in tabs (2026-12-14: an application window, --app, has no tabs, so every
        grammar or data opened from a folder page got a window of its own).
        The tabs open at the end of the previous run are opened again (open_tabs.h, www\php\open_tabs.js).
     7. When every window of this browser profile is closed, stops Apache and the programs it started that
        hold ports or audio devices (bp.exe, Csound, scsynth, sclang). Others (e.g. the terminal of the AI agent)
        are left running.
     Without Edge or Chrome, the default browser is opened and a message box stops the application.

    Compiled on MacOS or Linux with MinGW-w64 (see ../build-standalone.sh):
        x86_64-w64-mingw32-windres BolProcessor.rc -O coff -o BolProcessor.res
        x86_64-w64-mingw32-gcc -O2 -municode -mwindows -static -o BolProcessor.exe BolProcessor.c BolProcessor.res -lws2_32
    Maintenance (new versions of Apache, PHP, Visual C++ or Edge): see ../README.md
    2026-12-14 - by Claude
*/

#ifndef UNICODE
#define UNICODE
#endif
#ifndef _UNICODE
#define _UNICODE
#endif
#define WIN32_LEAN_AND_MEAN
#include <winsock2.h>
#include <ws2tcpip.h>
#include <windows.h>
#include <shellapi.h>
#include <tlhelp32.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <wchar.h>
#include <stdint.h>
#include <ctype.h>
#include "open_tabs.h"

#define APP_TITLE        L"Bol Processor"
#define FIRST_PORT       50000
#define PORT_TRIES       100
#ifndef SERVER_WAIT_MS
#define SERVER_WAIT_MS   60000   /* Apache normally answers in about 1 s, more at the first start if an antivirus checks its files */
#endif
#define HANDOFF_MS       4000    /* a browser ending this soon gave its window to another process */
#ifndef HTTPD_EXTRA_ARGS
#define HTTPD_EXTRA_ARGS L""   /* L" -X" for tests under Wine, where the worker process of Apache never gets its socket */
#endif
#define START_PAGE       "/php/index.php"
#define BIG              32768

static wchar_t Root[MAX_PATH];        /* folder of BolProcessor.exe, without final backslash */
static char RootUtf8[4 * MAX_PATH];   /* the same in UTF-8 with forward slashes, for httpd.conf and php.ini */
static FILE *Log = NULL;

/* ---------- small helpers ---------- */

static void LogLine(const char *format, ...) {
	if(Log == NULL) return;
	SYSTEMTIME t;
	GetLocalTime(&t);
	fprintf(Log, "%04d-%02d-%02d %02d:%02d:%02d ", t.wYear, t.wMonth, t.wDay, t.wHour, t.wMinute, t.wSecond);
	va_list args;
	va_start(args, format);
	vfprintf(Log, format, args);
	va_end(args);
	fputc('\n', Log);
	fflush(Log);
}

static void PathOf(wchar_t *out, const wchar_t *relative) {
	_snwprintf(out, MAX_PATH, L"%ls\\%ls", Root, relative);
	out[MAX_PATH - 1] = 0;
}

static int FileExists(const wchar_t *path) {
	DWORD a = GetFileAttributesW(path);
	return a != INVALID_FILE_ATTRIBUTES && !(a & FILE_ATTRIBUTE_DIRECTORY);
}

static void Utf8Of(const wchar_t *in, char *out, int size) {
	if(WideCharToMultiByte(CP_UTF8, 0, in, -1, out, size, NULL, NULL) == 0) out[0] = 0;
}

static void Message(UINT icon, const wchar_t *format, ...) {
	wchar_t text[4096];
	va_list args;
	va_start(args, format);
	_vsnwprintf(text, 4096, format, args);
	va_end(args);
	text[4095] = 0;
	MessageBoxW(NULL, text, APP_TITLE, icon | MB_OK | MB_SETFOREGROUND);
}

/* Reads a whole file (bytes), NULL if impossible. The caller frees it. */
static char *ReadWhole(const wchar_t *path, size_t *length) {
	FILE *f = _wfopen(path, L"rb");
	if(f == NULL) return NULL;
	fseek(f, 0, SEEK_END);
	long n = ftell(f);
	fseek(f, 0, SEEK_SET);
	if(n < 0) { fclose(f); return NULL; }
	char *buffer = (char*) malloc((size_t)n + 1);
	if(buffer == NULL) { fclose(f); return NULL; }
	size_t got = fread(buffer, 1, (size_t)n, f);
	fclose(f);
	buffer[got] = 0;
	if(length) *length = got;
	return buffer;
}

/* Last lines of a log file, for error messages */
static void TailOf(const wchar_t *path, wchar_t *out, int size) {
	out[0] = 0;
	size_t n;
	char *text = ReadWhole(path, &n);
	if(text == NULL) return;
	size_t start = n > 1200 ? n - 1200 : 0;
	while(start > 0 && start < n && text[start - 1] != '\n') start++;
	if(MultiByteToWideChar(CP_UTF8, 0, text + start, -1, out, size) == 0)
		MultiByteToWideChar(CP_ACP, 0, text + start, -1, out, size);
	out[size - 1] = 0;
	free(text);
}

/* ---------- templates ---------- */

/* Replaces every occurrence of each key by its value, writes the result. Returns 1 if done. */
static int WriteFromTemplate(const wchar_t *template_path, const wchar_t *out_path, const char **keys, const char **values, int count) {
	size_t n;
	char *text = ReadWhole(template_path, &n);
	if(text == NULL) {
		LogLine("Template not found: %ls", template_path);
		return 0;
	}
	FILE *out = _wfopen(out_path, L"wb");
	if(out == NULL) {
		LogLine("Cannot write %ls", out_path);
		free(text);
		return 0;
	}
	char *p = text;
	while(*p) {
		int matched = 0;
		if(*p == '@') {
			for(int k = 0; k < count; k++) {
				size_t len = strlen(keys[k]);
				if(strncmp(p, keys[k], len) == 0) {
					fputs(values[k], out);
					p += len;
					matched = 1;
					break;
				}
			}
		}
		if(!matched) fputc(*p++, out);
	}
	fclose(out);
	free(text);
	return 1;
}

/* IANA name of the time zone of Windows (e.g. "Europe/Paris") from the ICU of Windows 10 1903 and later,
   otherwise "UTC". PHP needs it for date(). */
static void TimeZoneName(char *out, int size) {
	strcpy(out, "UTC");
	HMODULE icu = LoadLibraryExW(L"icu.dll", NULL, LOAD_LIBRARY_SEARCH_SYSTEM32);
	if(icu == NULL) return;
	typedef int32_t (*ucal_getDefaultTimeZone_t)(uint16_t*, int32_t, int*);
	ucal_getDefaultTimeZone_t getzone = (ucal_getDefaultTimeZone_t) (void*) GetProcAddress(icu, "ucal_getDefaultTimeZone");
	if(getzone != NULL) {
		uint16_t zone[100];
		int status = 0;
		int32_t len = getzone(zone, 99, &status);
		if(status <= 0 && len > 0 && len < 99) {
			zone[len] = 0;
			char name[200];
			Utf8Of((wchar_t*) zone, name, sizeof(name));
			int ok = (strchr(name, '/') != NULL || strcmp(name, "UTC") == 0) && strstr(name, "Unknown") == NULL;
			for(char *c = name; *c && ok; c++)
				if(!(isalnum((unsigned char)*c) || strchr("/_-+", *c))) ok = 0;
			if(ok && (int) strlen(name) < size) strcpy(out, name);
		}
	}
	FreeLibrary(icu);
}

/* ---------- processes ---------- */

static int SameFile(const wchar_t *a, const wchar_t *b) {
	return _wcsicmp(a, b) == 0;
}

/* Ends the processes whose program is 'image' (full path): an Apache of this folder left running */
static void EndProcessesOf(const wchar_t *image) {
	HANDLE snap = CreateToolhelp32Snapshot(TH32CS_SNAPPROCESS, 0);
	if(snap == INVALID_HANDLE_VALUE) return;
	PROCESSENTRY32W entry;
	entry.dwSize = sizeof(entry);
	if(Process32FirstW(snap, &entry)) {
		do {
			if(_wcsicmp(entry.szExeFile, L"httpd.exe") != 0) continue;
			HANDLE h = OpenProcess(PROCESS_QUERY_LIMITED_INFORMATION | PROCESS_TERMINATE | SYNCHRONIZE, FALSE, entry.th32ProcessID);
			if(h == NULL) continue;
			wchar_t path[MAX_PATH];
			DWORD len = MAX_PATH;
			if(QueryFullProcessImageNameW(h, 0, path, &len) && SameFile(path, image)) {
				LogLine("Ending Apache left running (process %lu)", entry.th32ProcessID);
				TerminateProcess(h, 0);
				WaitForSingleObject(h, 3000);
			}
			CloseHandle(h);
		} while(Process32NextW(snap, &entry));
	}
	CloseHandle(snap);
}

/* Programs started by Apache that are ended with it: they hold ports or audio devices that the next start needs */
static int EndedWithApache(const wchar_t *name) {
	static const wchar_t *names[] = { L"httpd.exe", L"bp.exe", L"csound.exe", L"scsynth.exe", L"sclang.exe", NULL };
	for(int i = 0; names[i]; i++) if(_wcsicmp(name, names[i]) == 0) return 1;
	return 0;
}

static void BaseNameOf(const wchar_t *path, wchar_t *out) {
	const wchar_t *s = wcsrchr(path, L'\\');
	wcsncpy(out, s ? s + 1 : path, MAX_PATH - 1);
	out[MAX_PATH - 1] = 0;
}

/* Asks Apache to stop (event ap<PID>_shutdown of mpm_winnt, as "httpd -k shutdown" does), then ends what is left
   among the processes of the job: Apache and the programs of EndedWithApache() */
static void StopApache(HANDLE job, HANDLE apache, DWORD apache_pid) {
	wchar_t event_name[64];
	_snwprintf(event_name, 64, L"ap%lu_shutdown", apache_pid);
	HANDLE ev = OpenEventW(EVENT_MODIFY_STATE, FALSE, event_name);
	if(ev != NULL) {
		SetEvent(ev);
		CloseHandle(ev);
		if(WaitForSingleObject(apache, 5000) == WAIT_OBJECT_0) LogLine("Apache stopped");
	}
	struct { JOBOBJECT_BASIC_PROCESS_ID_LIST list; ULONG_PTR more[2048]; } ids;
	memset(&ids, 0, sizeof(ids));
	if(!QueryInformationJobObject(job, JobObjectBasicProcessIdList, &ids, sizeof(ids), NULL)) {
		TerminateProcess(apache, 0);
		return;
	}
	for(DWORD i = 0; i < ids.list.NumberOfProcessIdsInList; i++) {
		DWORD pid = (DWORD) ids.list.ProcessIdList[i];
		HANDLE h = OpenProcess(PROCESS_QUERY_LIMITED_INFORMATION | PROCESS_TERMINATE, FALSE, pid);
		if(h == NULL) continue;
		wchar_t path[MAX_PATH], name[MAX_PATH];
		DWORD len = MAX_PATH;
		if(QueryFullProcessImageNameW(h, 0, path, &len)) {
			BaseNameOf(path, name);
			if(EndedWithApache(name)) {
				LogLine("Ending %ls (process %lu)", name, pid);
				TerminateProcess(h, 0);
			}
		}
		CloseHandle(h);
	}
}

/* ---------- network ---------- */

static int PortFree(int port) {
	SOCKET s = socket(AF_INET, SOCK_STREAM, IPPROTO_TCP);
	if(s == INVALID_SOCKET) return 0;
	BOOL yes = TRUE;
	setsockopt(s, SOL_SOCKET, SO_EXCLUSIVEADDRUSE, (const char*) &yes, sizeof(yes));
	struct sockaddr_in a;
	memset(&a, 0, sizeof(a));
	a.sin_family = AF_INET;
	a.sin_port = htons((u_short) port);
	a.sin_addr.s_addr = htonl(INADDR_LOOPBACK);
	int ok = bind(s, (struct sockaddr*) &a, sizeof(a)) == 0;
	closesocket(s);
	return ok;
}

/* 1 if Apache answers an HTTP request on the port */
static int ServerAnswers(int port) {
	SOCKET s = socket(AF_INET, SOCK_STREAM, IPPROTO_TCP);
	if(s == INVALID_SOCKET) return 0;
	DWORD timeout = 2000;
	setsockopt(s, SOL_SOCKET, SO_RCVTIMEO, (const char*) &timeout, sizeof(timeout));
	struct sockaddr_in a;
	memset(&a, 0, sizeof(a));
	a.sin_family = AF_INET;
	a.sin_port = htons((u_short) port);
	a.sin_addr.s_addr = htonl(INADDR_LOOPBACK);
	int ok = 0;
	if(connect(s, (struct sockaddr*) &a, sizeof(a)) == 0) {
		const char *request = "HEAD /index.php HTTP/1.0\r\nHost: 127.0.0.1\r\n\r\n";
		if(send(s, request, (int) strlen(request), 0) > 0) {
			char answer[16];
			int n = recv(s, answer, sizeof(answer) - 1, 0);
			if(n >= 5 && strncmp(answer, "HTTP/", 5) == 0) ok = 1;
		}
	}
	closesocket(s);
	return ok;
}

static int ReadPortFile(void) {
	wchar_t path[MAX_PATH];
	PathOf(path, L"logs\\port.txt");
	char *text = ReadWhole(path, NULL);
	if(text == NULL) return 0;
	int port = atoi(text);
	free(text);
	return (port > 1024 && port < 65536) ? port : 0;
}

static void WritePortFile(int port) {
	wchar_t path[MAX_PATH];
	PathOf(path, L"logs\\port.txt");
	FILE *f = _wfopen(path, L"wb");
	if(f) { fprintf(f, "%d\n", port); fclose(f); }
}

/* ---------- tabs of the previous run ---------- */

static char TabUrls[TABS_MAX][TABS_URL];
static int TabCount = 0;

static double NowMs(void) {   /* ms since 1970, as microtime() of PHP */
	FILETIME t;
	GetSystemTimeAsFileTime(&t);
	ULARGE_INTEGER u;
	u.LowPart = t.dwLowDateTime;
	u.HighPart = t.dwHighDateTime;
	return (double) (u.QuadPart / 10000ULL) - 11644473600000.;
}

/* 1 if the file or folder named by the address (relative to www) exists: a page asks to create a missing file */
static int TabFileExists(const char *url) {
	const char *p = strchr(url, '=');
	if(p == NULL) return 1;   /* home page */
	char name[TABS_URL];
	int n = 0;
	for(p++; *p; p++) {
		int c;
		if(*p == '%' && sscanf(p + 1, "%2x", (unsigned int*) &c) == 1 && p[1] && p[2]) { name[n++] = (char) c; p += 2; }
		else name[n++] = *p;
	}
	name[n] = 0;
	wchar_t wide[TABS_URL], path[MAX_PATH + TABS_URL];
	if(MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, name, -1, wide, TABS_URL) == 0) return 0;
	_snwprintf(path, MAX_PATH + TABS_URL, L"%ls\\www\\%ls", Root, wide);
	path[MAX_PATH + TABS_URL - 1] = 0;
	for(wchar_t *c = path; *c; c++) if(*c == L'/') *c = L'\\';
	return GetFileAttributesW(path) != INVALID_FILE_ATTRIBUTES;
}

/* Reads the list of the previous run, then starts a new one (open_tabs.php writes only if the file exists) */
static void ReadOpenTabs(void) {
	wchar_t path[MAX_PATH];
	PathOf(path, L"tmp\\open_tabs.txt");
	char *text = ReadWhole(path, NULL);
	TabCount = TabsToOpen(text, TabUrls, TABS_MAX, TabFileExists);
	free(text);
	FILE *f = _wfopen(path, L"wb");
	if(f) fclose(f);
	LogLine("%d tab(s) to open again", TabCount);
}

static void WriteTabsEnd(double date) {
	wchar_t path[MAX_PATH];
	PathOf(path, L"tmp\\open_tabs.txt");
	FILE *f = _wfopen(path, L"ab");
	if(f) { fprintf(f, "E %.0f\n", date); fclose(f); }
}

/* ---------- browser ---------- */

static int RegistryAppPath(HKEY hive, const wchar_t *exe, wchar_t *out) {
	wchar_t key[256];
	_snwprintf(key, 256, L"SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\App Paths\\%ls", exe);
	DWORD size = MAX_PATH * sizeof(wchar_t);
	if(RegGetValueW(hive, key, NULL, RRF_RT_REG_SZ, NULL, out, &size) == ERROR_SUCCESS) {
		size_t len = wcslen(out);   /* some installers write the path between quotes */
		if(len > 1 && out[0] == L'"') { memmove(out, out + 1, len * sizeof(wchar_t)); len = wcslen(out); if(len && out[len - 1] == L'"') out[len - 1] = 0; }
		/* 2026-12-14 Only the program itself: another browser may have written its own path there */
		const wchar_t *name = wcsrchr(out, L'\\');
		name = name ? name + 1 : out;
		return _wcsicmp(name, exe) == 0 && FileExists(out);
	}
	return 0;
}

/* Microsoft Edge (part of Windows 10 and 11), otherwise Google Chrome. 0 if neither was found. */
static int FindBrowser(wchar_t *out) {
	static const wchar_t *exes[] = { L"msedge.exe", L"chrome.exe", NULL };
	static const wchar_t *folders[] = { L"Microsoft\\Edge\\Application\\msedge.exe", L"Google\\Chrome\\Application\\chrome.exe", NULL };
	static const wchar_t *bases[] = { L"ProgramFiles(x86)", L"ProgramFiles", L"LOCALAPPDATA", NULL };
	for(int i = 0; exes[i]; i++) {
		if(RegistryAppPath(HKEY_CURRENT_USER, exes[i], out) || RegistryAppPath(HKEY_LOCAL_MACHINE, exes[i], out)) return 1;
		for(int b = 0; bases[b]; b++) {
			wchar_t base[MAX_PATH];
			if(GetEnvironmentVariableW(bases[b], base, MAX_PATH) == 0) continue;
			_snwprintf(out, MAX_PATH, L"%ls\\%ls", base, folders[i]);
			if(FileExists(out)) return 1;
		}
	}
	out[0] = 0;
	return 0;
}

/* The browser profile of the application keeps nothing running once its windows are closed.
   *is_new: the size of the window is given (new profile, or a profile of a launcher giving 1500 x 900, too large
   for some screens, or of an application window, --app, whose size is kept apart: marker file "bp_window_v2" missing) */
static void PrepareProfile(const wchar_t *profile, int *is_new) {
	wchar_t marker[MAX_PATH];
	_snwprintf(marker, MAX_PATH, L"%ls\\bp_window_v2", profile);
	*is_new = !FileExists(marker);
	CreateDirectoryW(profile, NULL);
	FILE *m = _wfopen(marker, L"wb");
	if(m) { fputs("2026-12-14\n", m); fclose(m); }
	wchar_t local_state[MAX_PATH];
	_snwprintf(local_state, MAX_PATH, L"%ls\\Local State", profile);
	if(!FileExists(local_state)) {
		FILE *f = _wfopen(local_state, L"wb");
		if(f) {
			fputs("{\"background_mode\":{\"enabled\":false},\"browser\":{\"has_seen_welcome_page\":true}}", f);
			fclose(f);
		}
	}
}

/* 2026-12-14 Size of the first window: 1500 x 900 at most, within the work area of the main screen (without the
   taskbar) with a margin, in the units of the browser (pixels at 96 dpi; the launcher is DPI-aware, so the work area
   is in real pixels). 1500 x 900 was larger than a screen of 1920 x 1080 pixels at 125 %. */
static void WindowGeometry(wchar_t *out, size_t size) {
	RECT work;
	int width = 1500, height = 900, x = 40, y = 20;
	if(SystemParametersInfoW(SPI_GETWORKAREA, 0, &work, 0)) {
		int dpi = 96;
		HDC dc = GetDC(NULL);
		if(dc) { dpi = GetDeviceCaps(dc, LOGPIXELSX); ReleaseDC(NULL, dc); }
		if(dpi < 96) dpi = 96;
		int w = MulDiv(work.right - work.left, 96, dpi), h = MulDiv(work.bottom - work.top, 96, dpi);
		if(width > w - 60) width = w - 60;
		if(height > h - 40) height = h - 40;
		if(width < 600) width = 600;
		if(height < 400) height = 400;
		x = MulDiv(work.left, 96, dpi) + (w - width) / 2;
		y = MulDiv(work.top, 96, dpi) + (h - height) / 2;
	}
	_snwprintf(out, size, L" --window-size=%d,%d --window-position=%d,%d", width, height, x, y);
	out[size - 1] = 0;
}

static void BrowserCommand(wchar_t *command, const wchar_t *browser, int port, int first_time, int restore) {
	wchar_t profile[MAX_PATH], geometry[96] = L"";
	PathOf(profile, L"profile");
	if(first_time) WindowGeometry(geometry, 96);
	_snwprintf(command, BIG,
		L"\"%ls\" --user-data-dir=\"%ls\" --new-window"
		L" --no-first-run --no-default-browser-check --disable-sync --hide-crash-restore-bubble%ls"
		, browser, profile, geometry);
	command[BIG - 1] = 0;
	/* The tabs of the previous run, otherwise the home page (always for one more window) */
	size_t length = wcslen(command);
	int count = restore ? TabCount : 0, added = 0;
	for(int i = 0; i < count && length + TABS_URL + 64 < BIG; i++) {
		_snwprintf(command + length, BIG - length, L" http://127.0.0.1:%d%hs", port, TabUrls[i]);
		length += wcslen(command + length);
		added++;
	}
	if(added == 0) _snwprintf(command + length, BIG - length, L" http://127.0.0.1:%d" START_PAGE, port);
	command[BIG - 1] = 0;
}

/* ---------- main ---------- */

int WINAPI wWinMain(HINSTANCE instance, HINSTANCE previous, PWSTR arguments, int show) {
	(void) instance; (void) previous; (void) arguments; (void) show;
	SetErrorMode(SEM_FAILCRITICALERRORS);

	/* Folder of the application */
	if(GetModuleFileNameW(NULL, Root, MAX_PATH) == 0) return 1;
	wchar_t *slash = wcsrchr(Root, L'\\');
	if(slash) *slash = 0;
	Utf8Of(Root, RootUtf8, sizeof(RootUtf8));
	for(char *c = RootUtf8; *c; c++) if(*c == '\\') *c = '/';

	wchar_t path[MAX_PATH];
	PathOf(path, L"logs"); CreateDirectoryW(path, NULL);
	PathOf(path, L"tmp"); CreateDirectoryW(path, NULL);

	/* One copy per folder: the name of the mutex is made from the folder */
	wchar_t mutex_name[MAX_PATH + 64];
	unsigned long hash = 5381;
	for(wchar_t *c = Root; *c; c++) hash = hash * 33 + (unsigned long) towlower(*c);
	_snwprintf(mutex_name, MAX_PATH + 64, L"Local\\BolProcessorStandalone-%08lx", hash);
	HANDLE mutex = CreateMutexW(NULL, TRUE, mutex_name);
	int already_running = (mutex != NULL && GetLastError() == ERROR_ALREADY_EXISTS);

	WSADATA wsa;
	WSAStartup(MAKEWORD(2, 2), &wsa);

	wchar_t browser[MAX_PATH];
	int have_browser = FindBrowser(browser);
	wchar_t *command = (wchar_t*) malloc(BIG * sizeof(wchar_t));
	if(command == NULL) return 1;

	if(already_running) {
		/* Another window of the running application */
		int port = ReadPortFile();
		if(port == 0 || !ServerAnswers(port)) {
			Message(MB_ICONINFORMATION, L"The Bol Processor is starting or stopping. Try again in a moment.");
			return 0;
		}
		if(have_browser) {
			BrowserCommand(command, browser, port, 0, 0);
			STARTUPINFOW si; PROCESS_INFORMATION pi;
			memset(&si, 0, sizeof(si)); si.cb = sizeof(si);
			if(CreateProcessW(NULL, command, NULL, NULL, FALSE, 0, NULL, NULL, &si, &pi)) {
				CloseHandle(pi.hThread); CloseHandle(pi.hProcess);
			}
		}
		else {
			wchar_t url[128];
			_snwprintf(url, 128, L"http://127.0.0.1:%d" START_PAGE, port);
			ShellExecuteW(NULL, L"open", url, NULL, NULL, SW_SHOWNORMAL);
		}
		return 0;
	}

	PathOf(path, L"logs\\launcher.txt");
	Log = _wfopen(path, L"wbN"); /* N: not inherited by Apache */
	LogLine("Bol Processor standalone, folder %s", RootUtf8);

	/* Checks */
	wchar_t httpd[MAX_PATH], interface_index[MAX_PATH];
	PathOf(httpd, L"runtime\\apache\\bin\\httpd.exe");
	PathOf(interface_index, L"www\\php\\index.php");
	if(!FileExists(httpd)) {
		Message(MB_ICONERROR, L"Apache was not found in:\n%ls\n\nInstall the Bol Processor again with BolProcessorInstaller.exe.", httpd);
		return 1;
	}
	if(!FileExists(interface_index)) {
		Message(MB_ICONERROR, L"The Bol Processor is not installed in:\n%ls\\www\n\nRun BolProcessorInstaller.exe to install it.", Root);
		return 1;
	}
	/* Apache and PHP are compiled with Microsoft Visual C++: they need its runtime (vcruntime140.dll),
	   present in most installations of Windows, otherwise installed by BolProcessorInstaller.exe */
	HMODULE vc = LoadLibraryW(L"vcruntime140.dll");
	if(vc == NULL) {
		LogLine("vcruntime140.dll not found");
		if(MessageBoxW(NULL, L"The Microsoft Visual C++ Redistributable (x64), needed by the Bol Processor, is not installed.\n\n"
			L"Download it now? Install it, then start the Bol Processor again.", APP_TITLE, MB_ICONWARNING | MB_YESNO) == IDYES)
			ShellExecuteW(NULL, L"open", L"https://aka.ms/vc14/vc_redist.x64.exe", NULL, NULL, SW_SHOWNORMAL);
		return 1;
	}
	FreeLibrary(vc);

	/* An Apache of this folder still running (this program crashed or was ended) */
	EndProcessesOf(httpd);

	/* Port: the last one if it is free, so that the browser keeps what pages stored (by port) */
	int port = ReadPortFile();
	if(port == 0 || !PortFree(port)) {
		port = 0;
		for(int p = FIRST_PORT; p < FIRST_PORT + PORT_TRIES; p++)
			if(PortFree(p)) { port = p; break; }
	}
	if(port == 0) {
		Message(MB_ICONERROR, L"No free port was found between %d and %d.", FIRST_PORT, FIRST_PORT + PORT_TRIES - 1);
		return 1;
	}
	WritePortFile(port);
	LogLine("Port %d", port);

	/* httpd.conf and php.ini */
	char port_text[16], timezone[100];
	snprintf(port_text, sizeof(port_text), "%d", port);
	TimeZoneName(timezone, sizeof(timezone));
	LogLine("Time zone %s", timezone);
	const char *keys[] = { "@ROOT@", "@PORT@", "@TIMEZONE@" };
	const char *values[] = { RootUtf8, port_text, timezone };
	wchar_t template_path[MAX_PATH], out_path[MAX_PATH];
	PathOf(template_path, L"runtime\\conf\\httpd.conf.in");
	PathOf(out_path, L"runtime\\conf\\httpd.conf");
	int ok = WriteFromTemplate(template_path, out_path, keys, values, 3);
	PathOf(template_path, L"runtime\\conf\\php.ini.in");
	PathOf(out_path, L"runtime\\php\\php.ini");
	ok = ok && WriteFromTemplate(template_path, out_path, keys, values, 3);
	if(!ok) {
		Message(MB_ICONERROR, L"The configuration of Apache or PHP could not be written in:\n%ls\\runtime\n\nInstall the Bol Processor again with BolProcessorInstaller.exe.", Root);
		return 1;
	}

	/* Environment of Apache: the DLLs of PHP and of its extensions (libcrypto, libssh2...) are found through the PATH */
	wchar_t php_dir[MAX_PATH], apache_bin[MAX_PATH];
	PathOf(php_dir, L"runtime\\php");
	PathOf(apache_bin, L"runtime\\apache\\bin");
	wchar_t *old_path = (wchar_t*) malloc(BIG * sizeof(wchar_t));
	wchar_t *new_path = (wchar_t*) malloc(BIG * sizeof(wchar_t));
	if(old_path == NULL || new_path == NULL) return 1;
	if(GetEnvironmentVariableW(L"PATH", old_path, BIG) == 0) old_path[0] = 0;
	_snwprintf(new_path, BIG, L"%ls;%ls;%ls", php_dir, apache_bin, old_path);
	new_path[BIG - 1] = 0;
	SetEnvironmentVariableW(L"PATH", new_path);
	SetEnvironmentVariableW(L"PHPRC", php_dir);
	SetEnvironmentVariableW(L"BOLPROCESSOR_STANDALONE", L"windows");

	/* Apache, in a job so that what it started can be found when the application stops */
	wchar_t server_root[MAX_PATH], conf[MAX_PATH], console_log[MAX_PATH];
	PathOf(server_root, L"runtime\\apache");
	PathOf(conf, L"runtime\\conf\\httpd.conf");
	PathOf(console_log, L"logs\\httpd_console.txt");
	_snwprintf(command, BIG, L"\"%ls\" -d \"%ls\" -f \"%ls\"" HTTPD_EXTRA_ARGS, httpd, server_root, conf);
	SECURITY_ATTRIBUTES sa = { sizeof(sa), NULL, TRUE };
	HANDLE out = CreateFileW(console_log, GENERIC_WRITE, FILE_SHARE_READ | FILE_SHARE_WRITE, &sa, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL);
	STARTUPINFOW si; PROCESS_INFORMATION apache;
	memset(&si, 0, sizeof(si)); si.cb = sizeof(si);
	if(out != INVALID_HANDLE_VALUE) {
		si.dwFlags = STARTF_USESTDHANDLES;
		si.hStdInput = NULL;
		si.hStdOutput = out;
		si.hStdError = out;
	}
	HANDLE apache_job = CreateJobObjectW(NULL, NULL);
	if(!CreateProcessW(NULL, command, NULL, NULL, TRUE, CREATE_NO_WINDOW | CREATE_SUSPENDED, NULL, server_root, &si, &apache)) {
		Message(MB_ICONERROR, L"Apache could not be started (error %lu):\n%ls", GetLastError(), httpd);
		return 1;
	}
	if(apache_job && !AssignProcessToJobObject(apache_job, apache.hProcess))
		LogLine("Apache could not be put in a job (error %lu)", GetLastError());
	ResumeThread(apache.hThread);
	CloseHandle(apache.hThread);
	if(out != INVALID_HANDLE_VALUE) CloseHandle(out);
	LogLine("Apache started (process %lu)", apache.dwProcessId);

	/* Wait until it answers */
	int answered = 0;
	for(int waited = 0; waited < SERVER_WAIT_MS; waited += 200) {
		if(WaitForSingleObject(apache.hProcess, 0) == WAIT_OBJECT_0) break;
		if(ServerAnswers(port)) { answered = 1; break; }
		Sleep(200);
	}
	if(!answered) {
		wchar_t error_log[MAX_PATH], tail[1600], tail2[1600];
		PathOf(error_log, L"logs\\apache_error.log");
		TailOf(error_log, tail, 1600);
		TailOf(console_log, tail2, 1600);
		LogLine("Apache did not answer");
		Message(MB_ICONERROR, L"Apache did not start.\n\n%ls\n%ls\n\nIf a DLL is mentioned, install the latest Microsoft Visual C++ Redistributable (x64): https://aka.ms/vc14/vc_redist.x64.exe\n\nDetails are in %ls\\logs",
			tail, tail2, Root);
		if(apache_job) StopApache(apache_job, apache.hProcess, apache.dwProcessId);
		else TerminateProcess(apache.hProcess, 0);
		return 1;
	}
	LogLine("Apache answers");

	/* The window of the application */
	int handed_off = 0;
	if(have_browser) {
		wchar_t profile[MAX_PATH];
		PathOf(profile, L"profile");
		int first_time;
		PrepareProfile(profile, &first_time);
		ReadOpenTabs();
		BrowserCommand(command, browser, port, first_time, 1);
		LogLine("Browser: %ls", browser);
		LogLine("Command: %ls", command);
		HANDLE browser_job = CreateJobObjectW(NULL, NULL);
		PROCESS_INFORMATION pi;
		memset(&si, 0, sizeof(si)); si.cb = sizeof(si);
		DWORD started = GetTickCount();
		if(browser_job && CreateProcessW(NULL, command, NULL, NULL, FALSE, CREATE_SUSPENDED, NULL, NULL, &si, &pi)) {
			if(!AssignProcessToJobObject(browser_job, pi.hProcess)) LogLine("The browser could not be put in a job (error %lu)", GetLastError());
			ResumeThread(pi.hThread);
			CloseHandle(pi.hThread);
			/* Every process of the browser is in the job (its renderers in jobs of their own inside it):
			   the application ends when none is left, i.e. when all its windows are closed */
			for(;;) {
				JOBOBJECT_BASIC_ACCOUNTING_INFORMATION info;
				if(!QueryInformationJobObject(browser_job, JobObjectBasicAccountingInformation, &info, sizeof(info), NULL)) {
					WaitForSingleObject(pi.hProcess, INFINITE);
					break;
				}
				if(info.ActiveProcesses == 0) break;
				if(WaitForSingleObject(apache.hProcess, 500) == WAIT_OBJECT_0) {
					LogLine("Apache ended while the window was open");
					break;
				}
			}
			WriteTabsEnd(NowMs());
			CloseHandle(pi.hProcess);
			if(GetTickCount() - started < HANDOFF_MS) handed_off = 1; /* e.g. a browser of this profile was still running */
		}
		else {
			LogLine("The browser could not be started (error %lu)", GetLastError());
			handed_off = 1;
		}
		if(browser_job) CloseHandle(browser_job);
	}
	if(!have_browser || handed_off) {
		wchar_t url[128];
		_snwprintf(url, 128, L"http://127.0.0.1:%d" START_PAGE, port);
		if(!have_browser) ShellExecuteW(NULL, L"open", url, NULL, NULL, SW_SHOWNORMAL);
		LogLine("Waiting for the message box");
		Message(MB_ICONINFORMATION, L"The Bol Processor is running in your browser at:\n%ls\n\nClick OK to stop it when you have finished.", url);
	}

	LogLine("Stopping");
	if(apache_job) StopApache(apache_job, apache.hProcess, apache.dwProcessId);
	else TerminateProcess(apache.hProcess, 0);
	CloseHandle(apache.hProcess);
	LogLine("Done");
	if(Log) fclose(Log);
	if(mutex) { ReleaseMutex(mutex); CloseHandle(mutex); }
	WSACleanup();
	return 0;
}
