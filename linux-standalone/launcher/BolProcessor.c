/*  BolProcessor.c
    Standalone application of the Bol Processor on Linux: no XAMPP to install.
    Counterpart of ../../windows-standalone/launcher/BolProcessor.c and ../../macos-standalone/launcher/

    Copyright (c) 2026 by Bernard Bel and contributors
    Part of the Bol Processor (https://bolprocessor.org), BSD licence (License.txt at the root of the distribution).

    Compiled on the user's computer by install_standalone.sh (linux-scripts), with no library other than libc:
        gcc -O2 -I ../../windows-standalone/launcher -o BolProcessor BolProcessor.c

    Folder of the application (normally ~/BolProcessor):
        BolProcessor       this program
        runtime/conf/      httpd.conf.in and php.ini.in, templates of the files written at each start
        www/               the Bol Processor (php/, ctests/, bp3...), filled by install_standalone.sh. It may be a link.
        logs/              launcher.txt, apache_error.log, php_errors.log... (created here)
        tmp/               PHP sessions and uploads, configuration (created here)
        profile/           browser profile of the application's windows (created here, elsewhere for snap and flatpak browsers)

    What it does:
     1. Only one copy runs per folder: a second start opens one more window of the first.
     2. Ends the programs of this folder left running by a crash.
     3. Chooses a free port on 127.0.0.1 (the last one used if free, otherwise from 50000 on).
     4. Writes tmp/httpd.conf and tmp/php.ini from their templates.
     5. Starts php-cgi and Apache, those of the distribution, as the user: the interface finds the user's MIDI ports,
        sound and display. No service of the system is used or changed, and other computers can't reach this server.
        php-cgi rather than PHP-FPM: every distribution has it, and its package starts no service.
     6. Opens the interface in the user's browser (Chrome, Chromium, Edge, Brave, Vivaldi or Firefox) with a profile of its own.
        The tabs open at the end of the previous run are opened again (open_tabs.h, www/php/open_tabs.js).
     7. When every window of this profile is closed, stops Apache, PHP and the programs they started (Ended[]),
        recognised by the variable BOLPROCESSOR_FOLDER of their environment.
     Without any of these browsers, the default one is opened and a message box stops the application.

    Options: --stop (stops the copy running), --check (programs found, missing PHP extensions), --help
    Variable BOLPROCESSOR_BROWSER: command of another browser of the same families.
    2026-12-16 - by Claude
*/
#define _GNU_SOURCE
#include <arpa/inet.h>
#include <ctype.h>
#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <glob.h>
#include <limits.h>
#include <netinet/in.h>
#include <signal.h>
#include <stdarg.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/prctl.h>
#include <sys/socket.h>
#include <sys/stat.h>
#include <sys/time.h>
#include <sys/wait.h>
#include <time.h>
#include <unistd.h>
#include "open_tabs.h"

#define TITLE          "Bol Processor"
#define FIRST_PORT     50000
#define PORT_TRIES     100
#define SERVER_WAIT    60.      /* seconds */
#define HANDOFF        4.       /* a browser ending this soon gave its window to another process, or failed */
#define RESTARTS       3
#define PHP_PROCESSES  "32"     /* a page running the console keeps a process until the console ends, while other pages poll it */
#define START_PAGE     "/php/index.php"
#define MARKER         "BOLPROCESSOR_FOLDER"
#define PATHS          (PATH_MAX + 64)

static char Root[PATH_MAX];               /* folder of this program */
static char Httpd[PATHS], Modules[PATHS], MimeTypes[PATHS], Php[PATHS], Socket[PATHS], SocketDir[PATHS];
static FILE *Log = NULL;
static volatile sig_atomic_t Quit = 0;

/* Ended with the application: they hold ports or sound devices that the next start needs */
static const char *Ended[] = { "apache2", "httpd", "httpd-event", "httpd-worker", "httpd-prefork", "php-cgi", "bp3", "csound", "scsynth", "sclang", NULL };
/* PHP extensions used by the interface */
static const char *Extensions[] = { "curl", "gd", "mbstring", "simplexml", "xml", "zip", "posix", "openssl", "fileinfo", "ctype", "session", NULL };

/* ---------- small helpers ---------- */

static void Note(const char *format, ...) {
	if(Log == NULL) return;
	char date[32];
	time_t now = time(NULL);
	strftime(date, sizeof(date), "%Y-%m-%d %H:%M:%S ", localtime(&now));
	fputs(date, Log);
	va_list args;
	va_start(args, format);
	vfprintf(Log, format, args);
	va_end(args);
	fputc('\n', Log);
	fflush(Log);
}

static double Now(void) {       /* seconds since 1970 */
	struct timeval t;
	gettimeofday(&t, NULL);
	return (double) t.tv_sec + t.tv_usec / 1e6;
}

static void Pause(double seconds) {
	struct timespec t = { (time_t) seconds, (long) ((seconds - (time_t) seconds) * 1e9) };
	nanosleep(&t, NULL);        /* may be shortened by a signal, which is wanted */
}

static const char *PathOf(const char *relative) {
	static char path[4][PATHS];
	static int n = 0;
	n = (n + 1) % 4;
	snprintf(path[n], PATHS, "%s/%s", Root, relative);
	return path[n];
}

static int Exists(const char *path) { struct stat s; return stat(path, &s) == 0; }
static int IsProgram(const char *path) { struct stat s; return stat(path, &s) == 0 && S_ISREG(s.st_mode) && access(path, X_OK) == 0; }
static const char *BaseName(const char *path) { const char *s = strrchr(path, '/'); return s ? s + 1 : path; }

/* Reads a whole file, also those of /proc whose size is unknown. NULL if impossible. The caller frees it. */
static char *ReadWhole(const char *path, size_t *length) {
	int f = open(path, O_RDONLY | O_CLOEXEC);
	if(f < 0) return NULL;
	size_t size = 8192, n = 0;
	char *text = malloc(size + 1);
	while(text != NULL) {
		ssize_t got = read(f, text + n, size - n);
		if(got < 0 && errno == EINTR) continue;
		if(got <= 0) break;
		n += (size_t) got;
		if(n == size) {
			char *more = realloc(text, 2 * size + 1);
			if(more == NULL) break;
			text = more;
			size *= 2;
		}
	}
	close(f);
	if(text != NULL) text[n] = 0;
	if(length) *length = n;
	return text;
}

static int WriteText(const char *path, const char *text) {
	FILE *f = fopen(path, "we");
	if(f == NULL) return 0;
	int ok = fputs(text, f) >= 0;
	return fclose(f) == 0 && ok;
}

/* Last lines of a log file, for error messages */
static void AddTail(char *out, size_t size, const char *path) {
	size_t n = 0;
	char *text = ReadWhole(path, &n);
	if(text == NULL) return;
	size_t start = n > 600 ? n - 600 : 0;
	while(start > 0 && start < n && text[start - 1] != '\n') start++;
	size_t used = strlen(out);
	snprintf(out + used, size - used, "%s", text + start);
	free(text);
}

/* Program NAME in the folders of PATH, then in the usual ones (those of root are often not in the user's PATH) */
static int FindProgram(const char *name, char *out) {
	if(name[0] == '/') { snprintf(out, PATHS, "%s", name); return IsProgram(out); }
	const char *path = getenv("PATH");
	char all[16384];
	snprintf(all, sizeof(all), "%s:/usr/local/bin:/usr/bin:/bin:/usr/local/sbin:/usr/sbin:/sbin:/snap/bin", path ? path : "");
	for(char *save = NULL, *dir = strtok_r(all, ":", &save); dir; dir = strtok_r(NULL, ":", &save)) {
		if(strncmp(dir, "/opt/lampp", 10) == 0) continue;       /* XAMPP's programs need its libraries */
		snprintf(out, PATHS, "%s/%s", dir, name);
		if(IsProgram(out)) return 1;
	}
	out[0] = 0;
	return 0;
}

/* ---------- processes ---------- */

static void ResetSignals(void) {
	sigset_t none;
	sigemptyset(&none);
	sigprocmask(SIG_SETMASK, &none, NULL);
	signal(SIGINT, SIG_DFL); signal(SIGTERM, SIG_DFL); signal(SIGHUP, SIG_DFL); signal(SIGPIPE, SIG_DFL);
}

/* Starts a program in a session of its own. output: file for its messages, or NULL.
   with_us: a server, which the system ends if this program disappears. Returns its process number, -1 if it can't be started. */
static pid_t Start(char *const argv[], const char *output, int with_us) {
	int report[2];
	if(pipe2(report, O_CLOEXEC) != 0) return -1;
	pid_t parent = getpid(), pid = fork();
	if(pid == 0) {
		ResetSignals();
		setsid();
		if(with_us) {
			prctl(PR_SET_PDEATHSIG, SIGTERM);
			if(getppid() != parent) _exit(1);
			setenv(MARKER, Root, 1);
			setenv("BOLPROCESSOR_STANDALONE", "linux", 1);
			setenv("LC_ALL", "C.UTF-8", 1);                     /* UTF-8 file names in commands, and decimal points */
			setenv("PHP_FCGI_CHILDREN", PHP_PROCESSES, 1);
			setenv("PHP_FCGI_MAX_REQUESTS", "2000", 1);
			unsetenv("LD_LIBRARY_PATH");
			unsetenv("PHPRC");
			if(chdir(PathOf("www")) != 0) { /* not important */ }
		}
		int null = open("/dev/null", O_RDWR);
		int out = output ? open(output, O_WRONLY | O_CREAT | O_APPEND, 0644) : -1;
		dup2(null, 0);
		dup2(out >= 0 ? out : null, 1);
		dup2(out >= 0 ? out : null, 2);
		if(null > 2) close(null);
		if(out > 2) close(out);
		execv(argv[0], argv);
		int error = errno;
		if(write(report[1], &error, sizeof(error)) < 0) { /* nothing else to do */ }
		_exit(127);
	}
	close(report[1]);
	int error = 0;
	if(pid > 0 && read(report[0], &error, sizeof(error)) == sizeof(error)) {
		waitpid(pid, NULL, 0);
		Note("%s could not be started: %s", argv[0], strerror(error));
		pid = -1;
	}
	close(report[0]);
	return pid;
}

/* Runs a program and returns its output and messages (to be freed), NULL if it can't be started. *status: its exit code, or -1 */
static char *Output(char *const argv[], int *status, int messages) {
	int ends[2];
	if(status) *status = -1;
	if(pipe2(ends, O_CLOEXEC) != 0) return NULL;
	pid_t pid = fork();
	if(pid == 0) {
		ResetSignals();
		int null = open("/dev/null", O_RDWR);
		dup2(null, 0);
		dup2(ends[1], 1);
		dup2(messages ? ends[1] : null, 2);
		execv(argv[0], argv);
		_exit(127);
	}
	close(ends[1]);
	if(pid < 0) { close(ends[0]); return NULL; }
	size_t size = 65536, n = 0;
	char *text = malloc(size + 1), skip[4096];
	for(;;) {
		ssize_t got = (text && n < size) ? read(ends[0], text + n, size - n) : read(ends[0], skip, sizeof(skip));
		if(got < 0 && errno == EINTR) continue;
		if(got <= 0) break;
		if(text && n < size) n += (size_t) got;
	}
	close(ends[0]);
	if(text) text[n] = 0;
	int code;
	while(waitpid(pid, &code, 0) < 0) if(errno != EINTR) { code = -1; break; }
	if(status && code != -1 && WIFEXITED(code)) *status = WEXITSTATUS(code);
	return text;
}

/* Is process PID one of the programs of Ended[] started from this folder? Its name is written to 'name'. */
static int OurProgram(pid_t pid, char *name, size_t size) {
	char file[64], exe[PATHS];
	snprintf(file, sizeof(file), "/proc/%d/exe", (int) pid);
	ssize_t n = readlink(file, exe, sizeof(exe) - 1);
	if(n <= 0) return 0;                                         /* of another user */
	exe[n] = 0;
	char *deleted = strstr(exe, " (deleted)");                   /* replaced by an update */
	if(deleted) *deleted = 0;
	snprintf(name, size, "%s", BaseName(exe));
	int known = strncmp(name, "php-cgi", 7) == 0 || strncmp(name, "php8-cgi", 8) == 0;      /* e.g. php-cgi8.3 */
	for(int i = 0; Ended[i] && !known; i++) known = strcmp(name, Ended[i]) == 0;
	if(!known) return 0;
	snprintf(file, sizeof(file), "/proc/%d/environ", (int) pid);
	size_t length = 0;
	char *text = ReadWhole(file, &length), wanted[PATHS];
	if(text == NULL) return 0;
	int found = 0;
	snprintf(wanted, sizeof(wanted), MARKER "=%s", Root);
	for(size_t i = 0; i < length && !found; i += strlen(text + i) + 1) found = strcmp(text + i, wanted) == 0;
	free(text);
	return found;
}

/* Ends the programs of this folder. only: name starting with this, or NULL for all.
   Their end is not collected here but by Watch(): a process that has ended has no 'exe' any more, so it isn't counted. */
static void EndPrograms(const char *only) {
	for(int round = 0; round < 25; round++) {                    /* 2.5 s, then SIGKILL */
		int left = 0, php = 0;
		DIR *proc = opendir("/proc");
		if(proc == NULL) return;
		for(struct dirent *e; (e = readdir(proc)) != NULL;) {
			pid_t pid = (pid_t) atoi(e->d_name);
			char name[256];
			if(pid <= 1 || pid == getpid() || !OurProgram(pid, name, sizeof(name))) continue;
			if(only && strncmp(name, only, strlen(only)) != 0) continue;
			left++;
			if(strncmp(name, "php", 3) == 0) php++;
			else if(round == 0) Note("Ending %s (process %d)", name, (int) pid);
			if(round == 0) kill(pid, SIGTERM);
			if(round >= 20) kill(pid, SIGKILL);
		}
		closedir(proc);
		if(round == 0 && php > 0) Note("Ending PHP (%d processes)", php);
		if(left == 0) return;
		Pause(0.1);
	}
}

/* ---------- message boxes ---------- */

/* Returns 1 if the user answered, 0 if no program can display a message */
static int Message(int error, const char *format, ...) {
	char text[8192], tool[PATHS];
	va_list args;
	va_start(args, format);
	vsnprintf(text, sizeof(text), format, args);
	va_end(args);
	Note("Message: %s", text);
	fprintf(stderr, "%s\n", text);
	if(getenv("DISPLAY") == NULL && getenv("WAYLAND_DISPLAY") == NULL) return 0;
	char *lists[4][10] = {
		{ "zenity", error ? "--error" : "--info", "--no-markup", "--width=500", "--title=" TITLE, "--text", text, NULL },
		{ "kdialog", "--title", TITLE, error ? "--error" : "--msgbox", text, NULL },
		{ "yad", "--title=" TITLE, "--button=OK:0", "--no-markup", "--text", text, NULL },
		{ "xmessage", "-center", "-title", TITLE, text, NULL },
	};
	for(int i = 0; i < 4; i++) {
		if(!FindProgram(lists[i][0], tool)) continue;
		lists[i][0] = tool;
		pid_t pid = Start(lists[i], NULL, 0);
		int status = 0;
		if(pid < 0) continue;
		while(waitpid(pid, &status, 0) < 0) {
			if(errno != EINTR) return 1;
			if(Quit) { kill(pid, SIGTERM); return 1; }           /* --stop, end of the session */
		}
		if(WIFEXITED(status) && WEXITSTATUS(status) <= 1) return 1;
	}
	return 0;
}

/* ---------- Apache and PHP of the distribution ---------- */

static int FindServer(void) {
	static const char *programs[] = { "apache2", "httpd", NULL };
	static const char *folders[] = { "/usr/lib/apache2/modules", "/usr/lib64/httpd/modules", "/usr/lib/httpd/modules", "/etc/httpd/modules",
		"/usr/lib64/apache2", "/usr/lib/apache2", NULL };
	static const char *types[] = { "/etc/mime.types", "/etc/httpd/conf/mime.types", "/etc/apache2/mime.types", "/usr/share/mime.types", NULL };
	/* openSUSE: one program and one folder of modules for each type of Apache, 'httpd' being a script that chooses one */
	static const char *pairs[][2] = { { "/usr/sbin/httpd-event", "/usr/lib64/apache2-event" }, { "/usr/sbin/httpd-worker", "/usr/lib64/apache2-worker" },
		{ "/usr/sbin/httpd-prefork", "/usr/lib64/apache2-prefork" }, { NULL, NULL } };
	Httpd[0] = Modules[0] = Php[0] = 0;
	for(int i = 0; pairs[i][0] && !Httpd[0]; i++) if(IsProgram(pairs[i][0]) && Exists(pairs[i][1])) {
		strcpy(Httpd, pairs[i][0]);
		strcpy(Modules, pairs[i][1]);
	}
	for(int i = 0; !Httpd[0] && programs[i] && !FindProgram(programs[i], Httpd); i++) {}
	for(int i = 0; folders[i] && !Modules[0]; i++) {
		char file[PATHS];
		snprintf(file, sizeof(file), "%s/mod_proxy_fcgi.so", folders[i]);
		if(Exists(file)) snprintf(Modules, sizeof(Modules), "%s", folders[i]);
	}
	strcpy(MimeTypes, "/dev/null");
	for(int i = 0; types[i]; i++) if(Exists(types[i])) { strcpy(MimeTypes, types[i]); break; }
	if(!FindProgram("php-cgi", Php)) {
		glob_t g;                                                /* e.g. /usr/bin/php-cgi8.3: the last one is the most recent */
		if(glob("/usr/bin/php*cgi*", 0, NULL, &g) == 0) {
			for(size_t i = g.gl_pathc; i > 0 && !Php[0]; i--) if(IsProgram(g.gl_pathv[i - 1])) snprintf(Php, sizeof(Php), "%s", g.gl_pathv[i - 1]);
			globfree(&g);
		}
	}
	return Httpd[0] && Modules[0] && Php[0];
}

static void TimeZone(char *out, size_t size) {
	char link[PATHS] = "";
	const char *name = getenv("TZ");
	if(name && name[0] == ':') name++;
	if(name == NULL || strchr(name, '/') == NULL || name[0] == '/') {
		if(realpath("/etc/localtime", link) == NULL) link[0] = 0;
		name = strstr(link, "/zoneinfo/");
		if(name) name += strlen("/zoneinfo/");
	}
	char *text = NULL;
	if(name == NULL && (text = ReadWhole("/etc/timezone", NULL)) != NULL) name = strtok(text, " \r\n");
	int ok = name != NULL && name[0] && strlen(name) < size;
	for(const char *c = name; ok && *c; c++) if(!isalnum((unsigned char) *c) && !strchr("/_-+", *c)) ok = 0;
	if(ok && strncmp(name, "posix/", 6) == 0) name += 6;
	snprintf(out, size, "%s", ok ? name : "UTC");
	free(text);
}

/* Writes tmp/NAME from runtime/conf/NAME.in. A LoadModule line whose file doesn't exist is left out. */
static int Configure(const char *name, int port) {
	char source[PATHS], target[PATHS], zone[100], number[16], line[4 * PATHS], done[4 * PATHS];
	snprintf(source, sizeof(source), "%s/runtime/conf/%s.in", Root, name);
	snprintf(target, sizeof(target), "%s/tmp/%s", Root, name);
	snprintf(number, sizeof(number), "%d", port);
	TimeZone(zone, sizeof(zone));
	const char *keys[] = { "@ROOT@", "@PORT@", "@MODULES@", "@MIMETYPES@", "@SOCKET@", "@TIMEZONE@", NULL };
	const char *values[] = { Root, number, Modules, MimeTypes, Socket, zone };
	FILE *in = fopen(source, "re"), *out = in ? fopen(target, "we") : NULL;
	if(out == NULL) {
		Note("Can't write %s from %s: %s", target, source, strerror(errno));
		if(in) fclose(in);
		return 0;
	}
	while(fgets(line, sizeof(line), in)) {
		size_t n = 0;
		for(const char *p = line; *p && n < sizeof(done) - 1;) {
			int k = 0;
			if(*p == '@' && line[0] != '#' && line[0] != ';') while(keys[k] && strncmp(p, keys[k], strlen(keys[k])) != 0) k++;
			else k = 6;
			if(keys[k]) {
				n += (size_t) snprintf(done + n, sizeof(done) - n, "%s", values[k]);
				if(n >= sizeof(done)) n = sizeof(done) - 1;
				p += strlen(keys[k]);
			}
			else done[n++] = *p++;
		}
		done[n] = 0;
		if(strncmp(done, "LoadModule", 10) == 0) {
			char *a = strchr(done, '"'), *b = a ? strchr(a + 1, '"') : NULL;
			if(b) {
				*b = 0;
				int there = Exists(a + 1);
				*b = '"';
				if(!there) continue;
			}
		}
		fputs(done, out);
	}
	fclose(in);
	return fclose(out) == 0;
}

/* Fills missing[] with the extensions of Extensions[] that PHP doesn't load. 'load': one to add, or NULL */
static int MissingExtensions(const char *missing[], const char *load) {
	char option[64], *argv[] = { Php, "-c", (char*) PathOf("tmp/php.ini"), "-m", NULL, NULL, NULL };
	if(load) { snprintf(option, sizeof(option), "extension=%s", load); argv[3] = "-d"; argv[4] = option; argv[5] = "-m"; }
	char *text = Output(argv, NULL, 0);
	int count = 0;
	for(int i = 0; Extensions[i]; i++) {
		int found = 0;
		size_t length = strlen(Extensions[i]);
		for(const char *line = text; line && *line && !found; line = strchr(line, '\n') ? strchr(line, '\n') + 1 : NULL)
			found = strncasecmp(line, Extensions[i], length) == 0 && strchr("\r\n", line[length]) != NULL;
		if(!found) missing[count++] = Extensions[i];
	}
	free(text);
	return count;
}

/* Some distributions (Arch) install extensions without enabling them: they are added to php.ini.
   Returns the number of those that can't be loaded, with their names in 'names' */
static int EnableExtensions(char *names, size_t size) {
	const char *missing[16], *still[16];
	int count = MissingExtensions(missing, NULL), lost = 0;
	names[0] = 0;
	for(int i = 0; i < count; i++) {
		int left = MissingExtensions(still, missing[i]), there = 1;
		for(int k = 0; k < left; k++) if(strcmp(still[k], missing[i]) == 0) there = 0;
		if(there) {
			FILE *f = fopen(PathOf("tmp/php.ini"), "ae");
			if(f) { fprintf(f, "extension = %s\n", missing[i]); fclose(f); }
			continue;
		}
		lost++;
		snprintf(names + strlen(names), size - strlen(names), "%s%s", names[0] ? " " : "", missing[i]);
	}
	return lost;
}

/* ---------- network ---------- */

static int Connection(int port, int listening) {
	int s = socket(AF_INET, SOCK_STREAM | SOCK_CLOEXEC, 0), yes = 1;
	if(s < 0) return -1;
	struct sockaddr_in a;
	memset(&a, 0, sizeof(a));
	a.sin_family = AF_INET;
	a.sin_port = htons((unsigned short) port);
	a.sin_addr.s_addr = htonl(INADDR_LOOPBACK);
	setsockopt(s, SOL_SOCKET, SO_REUSEADDR, &yes, sizeof(yes));  /* as Apache does: connections of the former run are not in the way */
	int ok;
	if(listening) ok = bind(s, (struct sockaddr*) &a, sizeof(a)) == 0 && listen(s, 1) == 0;
	else ok = connect(s, (struct sockaddr*) &a, sizeof(a)) == 0;
	if(ok) return s;
	close(s);
	return -1;
}

static int PortFree(int port) {
	int s = Connection(port, 1);
	if(s >= 0) close(s);
	return s >= 0;
}

/* 1 if www/index.php answers (a redirection): an error 5xx means that PHP is not ready */
static int Answers(int port) {
	int s = Connection(port, 0);
	if(s < 0) return 0;
	struct timeval limit = { 5, 0 };
	setsockopt(s, SOL_SOCKET, SO_RCVTIMEO, &limit, sizeof(limit));
	const char *request = "HEAD /index.php HTTP/1.0\r\nHost: 127.0.0.1\r\n\r\n";
	char answer[16] = "";
	int ok = send(s, request, strlen(request), MSG_NOSIGNAL) > 0 && recv(s, answer, 12, MSG_WAITALL) == 12
		&& strncmp(answer, "HTTP/", 5) == 0 && (answer[9] == '3' || answer[9] == '2');
	close(s);
	return ok;
}

static int ReadPort(void) {
	char *text = ReadWhole(PathOf("logs/port.txt"), NULL);
	int port = text ? atoi(text) : 0;
	free(text);
	return port > 1024 && port < 65536 ? port : 0;
}

/* ---------- tabs of the previous run ---------- */

static char TabUrls[TABS_MAX][TABS_URL];
static int TabCount = 0;

/* 1 if the file or folder named by the address (relative to www) exists: a page asks to create a missing file */
static int TabFileExists(const char *url) {
	const char *p = strchr(url, '=');
	if(p == NULL) return 1;                                      /* home page */
	char name[TABS_URL], path[PATHS + TABS_URL];
	int n = 0;
	for(p++; *p; p++) {
		unsigned int c;
		if(*p == '%' && isxdigit((unsigned char) p[1]) && isxdigit((unsigned char) p[2]) && sscanf(p + 1, "%2x", &c) == 1) { name[n++] = (char) c; p += 2; }
		else name[n++] = *p;
	}
	name[n] = 0;
	snprintf(path, sizeof(path), "%s/www/%s", Root, name);
	return Exists(path);
}

/* Reads the list of the previous run, then starts a new one (open_tabs.php writes only if the file exists) */
static void ReadOpenTabs(void) {
	char *text = ReadWhole(PathOf("tmp/open_tabs.txt"), NULL);
	TabCount = TabsToOpen(text, TabUrls, TABS_MAX, TabFileExists);
	free(text);
	WriteText(PathOf("tmp/open_tabs.txt"), "");
	Note("%d tab(s) to open again", TabCount);
}

/* ---------- browser ---------- */

enum { CHROMIUM, FIREFOX };
typedef struct { const char *name; int family; const char *programs; const char *snap; const char *flatpak; } Browser;
/* In order of preference, after the default browser of the user. 'name' is looked for in the name of its .desktop file. */
static const Browser Browsers[] = {
	{ "chrome",   CHROMIUM, "google-chrome google-chrome-stable", NULL, "com.google.Chrome" },
	{ "chromium", CHROMIUM, "chromium chromium-browser", "chromium", "org.chromium.Chromium" },
	{ "edge",     CHROMIUM, "microsoft-edge microsoft-edge-stable", NULL, "com.microsoft.Edge" },
	{ "brave",    CHROMIUM, "brave-browser brave", "brave", "com.brave.Browser" },
	{ "vivaldi",  CHROMIUM, "vivaldi vivaldi-stable", "vivaldi", "com.vivaldi.Vivaldi" },
	{ "firefox",  FIREFOX,  "firefox firefox-esr", "firefox", "org.mozilla.firefox" },
	{ NULL, 0, NULL, NULL, NULL }
};
static int Family;
static char BrowserProgram[PATHS], FlatpakId[64], Profile[PATHS];

/* Sets BrowserProgram, FlatpakId, Family and Profile. A browser installed by snap or flatpak can only write in its own folder. */
static int UseBrowser(const Browser *b) {
	char programs[128], flatpak[PATHS];
	const char *home = getenv("HOME") ? getenv("HOME") : "";
	Family = b->family;
	FlatpakId[0] = 0;
	if(b->snap) {                                                /* first: /usr/bin/firefox of Ubuntu only starts the snap */
		snprintf(BrowserProgram, sizeof(BrowserProgram), "/snap/bin/%s", b->snap);
		if(Exists(BrowserProgram)) {
			snprintf(Profile, sizeof(Profile), "%s/snap/%s/common/bolprocessor-profile", home, b->snap);
			return 1;
		}
	}
	snprintf(programs, sizeof(programs), "%s", b->programs);
	for(char *save = NULL, *p = strtok_r(programs, " ", &save); p; p = strtok_r(NULL, " ", &save))
		if(FindProgram(p, BrowserProgram)) {
			snprintf(Profile, sizeof(Profile), "%s/profile/%s", Root, b->family == FIREFOX ? "firefox" : "chromium");
			return 1;
		}
	if(b->flatpak && FindProgram("flatpak", flatpak)) {
		char *argv[] = { flatpak, "info", (char*) b->flatpak, NULL };
		int status;
		free(Output(argv, &status, 0));
		if(status == 0) {
			strcpy(BrowserProgram, flatpak);
			snprintf(FlatpakId, sizeof(FlatpakId), "%s", b->flatpak);
			snprintf(Profile, sizeof(Profile), "%s/.var/app/%s/data/bolprocessor-profile", home, b->flatpak);
			return 1;
		}
	}
	return 0;
}

static int FindBrowser(void) {
	const char *wanted = getenv("BOLPROCESSOR_BROWSER");
	if(wanted && wanted[0] && FindProgram(wanted, BrowserProgram)) {
		Family = strcasestr(wanted, "firefox") || strcasestr(wanted, "librewolf") ? FIREFOX : CHROMIUM;
		snprintf(Profile, sizeof(Profile), "%s/profile/%s", Root, Family == FIREFOX ? "firefox" : "chromium");
		return 1;
	}
	char tool[PATHS];
	if(FindProgram("xdg-settings", tool)) {
		char *argv[] = { tool, "get", "default-web-browser", NULL };
		char *text = Output(argv, NULL, 0);
		for(int i = 0; text && Browsers[i].name; i++)
			if(strcasestr(text, Browsers[i].name) && UseBrowser(&Browsers[i])) { free(text); return 1; }
		free(text);
	}
	for(int i = 0; Browsers[i].name; i++) if(UseBrowser(&Browsers[i])) return 1;
	return 0;
}

static void MakeFolders(const char *path) {
	char p[PATHS];
	snprintf(p, sizeof(p), "%s", path);
	for(char *s = p + 1; *s; s++) if(*s == '/') { *s = 0; mkdir(p, 0755); *s = '/'; }
	mkdir(p, 0700);
}

static void PrepareProfile(void) {
	char file[PATHS + 32];
	MakeFolders(Profile);
	if(Family == FIREFOX) {
		/* No welcome pages, no question about the default browser, and no pages restored after a crash (a performance would play again) */
		snprintf(file, sizeof(file), "%s/user.js", Profile);
		WriteText(file, "// Written by the Bol Processor at each start\n"
			"user_pref(\"browser.aboutwelcome.enabled\", false);\n"
			"user_pref(\"browser.startup.homepage_override.mstone\", \"ignore\");\n"
			"user_pref(\"browser.startup.page\", 0);\n"
			"user_pref(\"browser.shell.checkDefaultBrowser\", false);\n"
			"user_pref(\"browser.sessionstore.resume_from_crash\", false);\n"
			"user_pref(\"datareporting.policy.dataSubmissionEnabled\", false);\n"
			"user_pref(\"datareporting.policy.dataSubmissionPolicyBypassNotification\", true);\n"
			"user_pref(\"termsofuse.bypassNotification\", true);\n"
			"user_pref(\"trailhead.firstrun.didSeeAboutWelcome\", true);\n");
	}
	else {
		snprintf(file, sizeof(file), "%s/Local State", Profile);
		if(!Exists(file)) WriteText(file, "{\"background_mode\":{\"enabled\":false}}");
		/* Size of the first window. Not with the option --window-size, which also applied to the small windows (produce.php, settings...) */
		snprintf(file, sizeof(file), "%s/Default", Profile);
		MakeFolders(file);
		snprintf(file, sizeof(file), "%s/Default/Preferences", Profile);
		if(!Exists(file)) WriteText(file, "{\"browser\":{\"window_placement\":{\"left\":40,\"top\":40,\"right\":1440,\"bottom\":890,\"maximized\":false}}}");
	}
}

/* Opens the tabs of the previous run (restore), otherwise the home page */
static pid_t OpenBrowser(int port, int restore) {
	static char urls[TABS_MAX + 1][TABS_URL + 64], profile[PATHS + 32];
	char *argv[TABS_MAX + 32];
	int n = 0, count = restore ? TabCount : 0;
	argv[n++] = BrowserProgram;
	if(FlatpakId[0]) { argv[n++] = "run"; argv[n++] = FlatpakId; }
	if(Family == FIREFOX) {
		argv[n++] = "--class"; argv[n++] = "BolProcessor";
		argv[n++] = "--profile"; argv[n++] = Profile;
		if(!restore) argv[n++] = "--new-window";                 /* in the copy running with this profile */
	}
	else {
		snprintf(profile, sizeof(profile), "--user-data-dir=%s", Profile);
		argv[n++] = profile;
		argv[n++] = "--class=BolProcessor";
		argv[n++] = "--new-window";
		argv[n++] = "--no-first-run"; argv[n++] = "--no-default-browser-check"; argv[n++] = "--disable-sync";
		argv[n++] = "--hide-crash-restore-bubble";
		argv[n++] = "--password-store=basic";                    /* no question about the keyring of the desktop */
	}
	for(int i = 0; i < count; i++) {
		snprintf(urls[i], sizeof(urls[i]), "http://127.0.0.1:%d%s", port, TabUrls[i]);
		argv[n++] = urls[i];
	}
	if(count == 0) {
		snprintf(urls[0], sizeof(urls[0]), "http://127.0.0.1:%d" START_PAGE, port);
		argv[n++] = urls[0];
	}
	argv[n] = NULL;
	Note("Browser: %s %s, profile %s", BrowserProgram, FlatpakId, Profile);
	return Start(argv, PathOf("logs/browser.txt"), 0);
}

/* Is a browser running with our profile? Firefox may start again in another process (update), and scripts may start
   the browser in the background. The processes of its pages, and those reporting crashes, don't count. */
static int BrowserRunning(void) {
	int found = 0;
	DIR *proc = opendir("/proc");
	if(proc == NULL) return 0;
	for(struct dirent *e; !found && (e = readdir(proc)) != NULL;) {
		char file[300];
		size_t length = 0, profile = strlen(Profile);
		if(!isdigit((unsigned char) e->d_name[0]) || atoi(e->d_name) == getpid()) continue;
		snprintf(file, sizeof(file), "/proc/%s/cmdline", e->d_name);
		char *text = ReadWhole(file, &length);
		if(text == NULL) continue;
		int ours = 0, secondary = length > 0 && strstr(text, "crash") != NULL;
		for(size_t i = 0; i < length; i += strlen(text + i) + 1) {
			const char *a = text + i;
			if(strncmp(a, "--type=", 7) == 0 || strcmp(a, "-contentproc") == 0) secondary = 1;
			if(strncmp(a, "--user-data-dir=", 16) == 0) a += 16;
			if(strncmp(a, Profile, profile) == 0 && a[profile] == 0) ours = 1;
		}
		found = ours && !secondary;
		free(text);
	}
	closedir(proc);
	return found;
}

/* ---------- main ---------- */

static void OnSignal(int number) { (void) number; Quit = 1; }

static pid_t PhpPid = 0, HttpdPid = 0;

static int StartPhp(void) {
	unlink(Socket);
	char *argv[] = { Php, "-c", (char*) PathOf("tmp/php.ini"), "-b", Socket, NULL };
	PhpPid = Start(argv, PathOf("logs/php_console.txt"), 1);
	if(PhpPid < 0) return 0;
	Note("%s started (process %d)", Php, (int) PhpPid);
	for(int i = 0; i < 100 && !Exists(Socket) && waitpid(PhpPid, NULL, WNOHANG) == 0; i++) Pause(0.05);
	return Exists(Socket);
}

static int StartHttpd(void) {
	unlink(PathOf("logs/httpd.pid"));
	char *argv[] = { Httpd, "-D", "FOREGROUND", "-f", (char*) PathOf("tmp/httpd.conf"), NULL };
	HttpdPid = Start(argv, PathOf("logs/httpd_console.txt"), 1);
	if(HttpdPid < 0) return 0;
	Note("%s started (process %d)", Httpd, (int) HttpdPid);
	return 1;
}

static void Stop(void) {
	Note("Stopping");
	EndPrograms(NULL);
	unlink(Socket);
	rmdir(SocketDir);
	Note("Done");
}

/* Apache or PHP ended by itself: it is started again, RESTARTS times at most. Collects the end of every child. */
static void Watch(pid_t browser, int *browser_ended) {
	static int restarts = 0;
	int status;
	for(pid_t pid; (pid = waitpid(-1, &status, WNOHANG)) > 0;) {
		if(pid == browser) { *browser_ended = 1; continue; }
		if(pid != PhpPid && pid != HttpdPid) continue;
		int is_php = pid == PhpPid;
		Note("%s ended unexpectedly (status %d)", is_php ? "PHP" : "Apache", status);
		if(Quit || restarts++ >= RESTARTS) continue;
		EndPrograms(is_php ? BaseName(Php) : BaseName(Httpd));   /* the processes it left */
		if(is_php) StartPhp(); else StartHttpd();
	}
}

static int Check(void) {
	char names[256];
	int ok = FindServer();
	printf("Apache: %s\nModules of Apache: %s\nPHP: %s\n", Httpd[0] ? Httpd : "not found", Modules[0] ? Modules : "not found", Php[0] ? Php : "not found");
	if(Php[0]) {
		mkdir(PathOf("tmp"), 0755);
		if(!Configure("php.ini", 0)) ok = 0;
		else if(EnableExtensions(names, sizeof(names)) > 0) { printf("Missing PHP extensions: %s\n", names); ok = 0; }
		else printf("PHP extensions: complete\n");
	}
	printf("Browser: %s %s\n", FindBrowser() ? BrowserProgram : "none of those known, the default browser will be used", FlatpakId);
	return ok ? 0 : 1;
}

int main(int argc, char **argv) {
	ssize_t n = readlink("/proc/self/exe", Root, sizeof(Root) - 1);
	if(n <= 0) return 1;
	Root[n] = 0;
	*strrchr(Root, '/') = 0;
	const char *option = argc > 1 ? argv[1] : "";
	if(strcmp(option, "--help") == 0) {
		printf("Bol Processor. Options:\n  --stop   stop the copy running\n  --check  show the programs used, and the missing PHP extensions\n");
		return 0;
	}
	if(geteuid() == 0 && getenv("BOLPROCESSOR_ALLOW_ROOT") == NULL) {
		Message(1, "Start the Bol Processor from your own account, without ‘sudo’.");
		return 1;
	}
	if(strpbrk(Root, "\"\\$%@|")) {                               /* they have a meaning in the configuration of Apache */
		Message(1, "The path of the folder must not contain any of these characters: \" \\ $ %% @ |\n\n%s", Root);
		return 1;
	}
	if(strcmp(option, "--check") == 0) return Check();

	mkdir(PathOf("logs"), 0755);
	mkdir(PathOf("tmp"), 0755);

	/* One copy per folder. The lock file holds the process number. */
	int lock = open(PathOf("logs/launcher.lock"), O_CREAT | O_RDWR | O_CLOEXEC, 0644);
	if(lock < 0) {
		Message(1, "Files can't be written in this folder, which must belong to you:\n\n%s", Root);
		return 1;
	}
	int running = flock(lock, LOCK_EX | LOCK_NB) != 0 && errno == EWOULDBLOCK;
	if(strcmp(option, "--stop") == 0) {
		char text[32] = "";
		if(!running) return 0;
		if(read(lock, text, sizeof(text) - 1) <= 0 || atoi(text) <= 1) return 1;
		kill((pid_t) atoi(text), SIGTERM);
		for(int i = 0; i < 100; i++) {
			if(flock(lock, LOCK_EX | LOCK_NB) == 0) return 0;
			Pause(0.1);
		}
		return 1;
	}
	if(running) {                                                /* one more window of the copy running */
		int port = ReadPort();
		if(port == 0 || !Answers(port)) {
			Message(0, "The Bol Processor is starting or stopping. Try again in a moment.");
			return 0;
		}
		if(FindBrowser()) OpenBrowser(port, 0);
		return 0;
	}
	if(ftruncate(lock, 0) == 0) dprintf(lock, "%d\n", (int) getpid());

	Log = fopen(PathOf("logs/launcher.txt"), "we");
	Note("Bol Processor standalone, folder %s", Root);
	struct sigaction action;
	memset(&action, 0, sizeof(action));
	action.sa_handler = OnSignal;                                /* no SA_RESTART: waits are interrupted */
	sigaction(SIGINT, &action, NULL);
	sigaction(SIGTERM, &action, NULL);
	sigaction(SIGHUP, &action, NULL);
	signal(SIGPIPE, SIG_IGN);

	if(!Exists(PathOf("www/php/index.php"))) {
		Message(1, "The files of the Bol Processor were not found in:\n\n%s/www\n\nIf this folder is on another disk, connect it. Otherwise run install_standalone.sh again.", Root);
		return 1;
	}
	if(!FindServer()) {
		Message(1, "%s%s%swas not found on this computer. Run install_standalone.sh again: it will install it.",
			Php[0] ? "" : "PHP (php-cgi) ", !Php[0] && !(Httpd[0] && Modules[0]) ? "and " : "", Httpd[0] && Modules[0] ? "" : "Apache ");
		return 1;
	}
	EndPrograms(NULL);                                           /* those of a former run that crashed */

	/* The same port is used next time, so that the pages find what they stored in the browser */
	int port = ReadPort();
	if(port == 0 || !PortFree(port)) {
		port = 0;
		for(int p = FIRST_PORT; p < FIRST_PORT + PORT_TRIES && port == 0; p++) if(PortFree(p)) port = p;
	}
	if(port == 0) {
		Message(1, "No free port was found between %d and %d.", FIRST_PORT, FIRST_PORT + PORT_TRIES - 1);
		return 1;
	}
	char text[32], names[256];
	snprintf(text, sizeof(text), "%d\n", port);
	WriteText(PathOf("logs/port.txt"), text);
	Note("Port %d", port);

	/* The socket of PHP, in a folder that only the user can enter. Its path has 107 characters at most, so it isn't in our folder. */
	const char *base = getenv("XDG_RUNTIME_DIR");
	if(base == NULL || strlen(base) > 60 || access(base, W_OK) != 0) base = "/tmp";
	snprintf(SocketDir, sizeof(SocketDir), "%s/bolprocessor-XXXXXX", base);
	if(mkdtemp(SocketDir) == NULL) {
		Message(1, "A folder could not be created in %s", base);
		return 1;
	}
	snprintf(Socket, sizeof(Socket), "%s/php.sock", SocketDir);

	if(!Configure("httpd.conf", port) || !Configure("php.ini", port)) {
		rmdir(SocketDir);
		Message(1, "The configuration of the web server could not be written in:\n\n%s/tmp\n\nRun install_standalone.sh again.", Root);
		return 1;
	}
	if(EnableExtensions(names, sizeof(names)) > 0) Note("Missing PHP extensions: %s", names);
	unlink(PathOf("logs/php_console.txt"));
	unlink(PathOf("logs/httpd_console.txt"));
	unlink(PathOf("logs/browser.txt"));

	int answered = 0;
	if(StartPhp() && StartHttpd()) {
		double end = Now() + SERVER_WAIT;
		while(!Quit && Now() < end) {
			if(waitpid(HttpdPid, NULL, WNOHANG) != 0 || waitpid(PhpPid, NULL, WNOHANG) != 0) break;
			if(Answers(port)) { answered = 1; break; }
			Pause(0.1);
		}
	}
	if(!answered) {
		Stop();
		if(Quit) return 0;
		char tail[4096] = "";
		AddTail(tail, sizeof(tail), PathOf("logs/httpd_console.txt"));
		AddTail(tail, sizeof(tail), PathOf("logs/apache_error.log"));
		AddTail(tail, sizeof(tail), PathOf("logs/php_console.txt"));
		Message(1, "The web server did not start.\n\n%s\nDetails are in %s/logs", tail, Root);
		return 1;
	}
	Note("The server answers");

	int shown = 0, ended = 0;
	if(FindBrowser()) {
		PrepareProfile();
		ReadOpenTabs();
		double started = Now();
		pid_t browser = OpenBrowser(port, 1);
		while(browser > 0 && !Quit) {
			Watch(browser, &ended);
			if(ended && !BrowserRunning()) break;
			Pause(0.5);
		}
		FILE *f = fopen(PathOf("tmp/open_tabs.txt"), "ae");
		if(f) { fprintf(f, "E %.0f\n", Now() * 1000.); fclose(f); }
		shown = browser > 0 && (Quit || Now() - started > HANDOFF);
		if(Quit && browser > 0 && !ended) kill(browser, SIGTERM);
	}
	if(!shown && !Quit) {
		char url[128], tool[PATHS];
		snprintf(url, sizeof(url), "http://127.0.0.1:%d" START_PAGE, port);
		if(FindProgram("xdg-open", tool)) {
			char *open[] = { tool, url, NULL };
			Start(open, NULL, 0);
		}
		if(!Message(0, "The Bol Processor is running in your browser at:\n%s\n\nClick OK to stop it when you have finished.", url)) {
			Note("No message can be displayed: waiting for a signal, or for ‘BolProcessor --stop’");
			while(!Quit) { Watch(0, &ended); Pause(0.5); }
		}
	}
	Stop();
	return 0;
}
