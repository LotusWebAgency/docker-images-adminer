/* x86-64-v3 gate for the -v3 images' executables.
 *
 * A v3 build is compiled with -march=x86-64-v3 and dies with SIGILL, at some
 * arbitrary point, on a CPU without AVX2/BMI/FMA. This check exits 127 with a
 * message that names the fix instead. glibc 2.44 no longer enforces the
 * ISA-needed GNU property, so the loader would not refuse the binary.
 *
 * It sits in .preinit_array, not in a constructor: an executable that links
 * shared libraries built with the same v3 flags has glibc run their
 * initializers before any constructor of the executable, but after its
 * preinit functions. (A library with IFUNC relocations would run even
 * earlier.) Preinit runs after libc's early init, so write() and _exit() are
 * safe.
 *
 * Compile it on its own with the baseline flags and link it only into
 * executables, so neither PGO nor LTO can inline or drop it. ISA_GATE_IMAGE is
 * a -D string macro naming the image in the message.
 */
#include <unistd.h>

#ifndef ISA_GATE_IMAGE
#define ISA_GATE_IMAGE "image"
#endif

#define ISA_GATE_MESSAGE \
	ISA_GATE_IMAGE ": this build requires an x86-64-v3 CPU (AVX2, BMI1/2, FMA); this CPU does not support it. " \
	"Use the image tag without the -v3 suffix.\n"

__attribute__((used, noinline))
static void lwa_isa_gate(void)
{
	__builtin_cpu_init();
	if (!__builtin_cpu_supports("x86-64-v3")) {
		static const char message[] = ISA_GATE_MESSAGE;
		ssize_t ignored = write(2, message, sizeof(message) - 1);
		(void)ignored;
		_exit(127);
	}
}

__attribute__((section(".preinit_array"), used))
static void (*lwa_isa_gate_entry)(void) = lwa_isa_gate;
